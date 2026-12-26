<?php

namespace Iquesters\SocialEngagement\Instagram;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Iquesters\Foundation\System\Traits\Loggable;
use Iquesters\SocialEngagement\Models\SocialAccount;
use Iquesters\SocialEngagement\Support\Settings;

/**
 * The Instagram API with Facebook Login: connecting an account, and the posts that name it.
 * It never posts or changes anything on Instagram, so every call is safe to repeat. The account must be a business or creator
 * one, linked to a Facebook Page. Tokens and the app secret go in the request's header or
 * body, never in an address, so no log can hold them.
 */
class InstagramClient
{
    use Loggable;

    private const GRAPH = 'https://graph.facebook.com/';

    /** To list the person's Pages, be told about posts that name the account (pages_manage_metadata), and read those. */
    private const SCOPES = ['pages_show_list', 'pages_read_engagement', 'pages_manage_metadata', 'instagram_basic', 'instagram_manage_comments'];

    private const POST_FIELDS = 'id,caption,media_type,media_url,thumbnail_url,children{media_type,media_url,thumbnail_url},permalink,timestamp,like_count,comments_count,username';

    private const PAGE_FIELDS = 'id,access_token,instagram_business_account{id,username}';

    /** Graph error codes: the token or a permission is gone. */
    private const STOPPED = [10, ...self::SIGNED_OUT];

    private const SIGNED_OUT = [102, 190];

    /**
     * What Instagram answers about a post it doesn't find, code => words of its message: "This is
     * not a valid organic media" (deleted or made private) and "Param media_id is not a valid
     * instagram media ID" (it never was one). The same codes also come when a permission is gone or
     * the account itself can't be read: that says nothing about the post.
     */
    private const NOT_FOUND = [10 => 'organic media', 100 => 'media_id'];

    /** Whether the Meta app is set up (Modules > Settings). */
    public function ready(): bool
    {
        return Settings::conf()->facebook_app_id !== '' && Settings::conf()->facebook_app_secret !== '';
    }

    /** Facebook's own page, where the person signs in and allows it. */
    public function loginUrl(string $state, string $returnTo): string
    {
        return 'https://www.facebook.com/'.Settings::conf()->graph_version.'/dialog/oauth?'.http_build_query([
            'client_id' => Settings::conf()->facebook_app_id,
            'redirect_uri' => $returnTo,
            'state' => $state,
            'response_type' => 'code',
            'scope' => implode(',', self::SCOPES),
        ]);
    }

    /**
     * The Instagram accounts of the person who came back with this code. The Page's token is
     * kept, not theirs: made from a long-lived one, it doesn't run out by itself.
     *
     * @return list<array{external_id: string, username: string, page_id: string, access_token: string}>
     */
    public function accounts(string $code, string $returnTo): array
    {
        $app = ['client_id' => Settings::conf()->facebook_app_id, 'client_secret' => Settings::conf()->facebook_app_secret];
        $short = $this->token($app + ['redirect_uri' => $returnTo, 'code' => $code]);
        $long = $this->token($app + ['grant_type' => 'fb_exchange_token', 'fb_exchange_token' => $short]);

        $pages = [];
        $after = null;
        do {
            $answer = $this->get('me/accounts', $long, ['fields' => self::PAGE_FIELDS, 'limit' => 100, 'after' => $after]);
            foreach ((array) $answer->json('data') as $page) {
                $pages[(string) $page['id']] = $page;
            }
            $after = $this->next($answer, $after);
        } while ($after !== null && count($pages) < 500);

        // Facebook leaves some chosen Pages out of that list, such as one owned by a business: asked one by one.
        foreach ($this->chosenPages($long) as $id) {
            $pages[$id] ??= (array) $this->get(rawurlencode($id), $long, ['fields' => self::PAGE_FIELDS])->json();
        }

        $accounts = [];
        foreach ($pages as $id => $page) {
            if (! empty($page['instagram_business_account']['id']) && ! empty($page['access_token'])) {
                $accounts[] = [
                    'external_id' => (string) $page['instagram_business_account']['id'],
                    'username' => (string) ($page['instagram_business_account']['username'] ?? ''),
                    'page_id' => (string) $id,
                    'access_token' => (string) $page['access_token'],
                ];
            }
        }

        return $accounts;
    }

    /**
     * The Pages the person chose on Facebook's page; empty when they allowed all of them. A POST
     * that Facebook treats as a GET, so the token stays out of the address.
     *
     * @return list<string>
     */
    private function chosenPages(string $token): array
    {
        $app = Settings::conf()->facebook_app_id.'|'.Settings::conf()->facebook_app_secret;
        $answer = $this->send(fn () => $this->http()->withToken($app)->asForm()->post($this->address('debug_token'), ['method' => 'get', 'input_token' => $token]));
        $scope = collect((array) $answer->json('data.granular_scopes'))->firstWhere('scope', 'pages_show_list');

        return array_map('strval', array_slice((array) ($scope['target_ids'] ?? []), 0, 100));
    }

    /**
     * Posts that name this account in their text, asked in one call.
     *
     * @param  list<string>  $mediaIds  at most 50
     * @return array<string, array<string, mixed>|null> null: Instagram doesn't find it; left out: no answer about it
     *
     * @throws InstagramFailed no answer about any of them; ConnectionStopped when a permission is gone
     */
    public function mentioned(SocialAccount $account, array $mediaIds): array
    {
        $calls = array_map(fn (string $id) => [
            'method' => 'GET',
            'relative_url' => Settings::conf()->graph_version.'/'.rawurlencode($account->external_id).'?'.http_build_query(['fields' => 'mentioned_media.media_id('.$id.'){'.self::POST_FIELDS.'}']),
        ], $mediaIds);
        $answers = (array) $this->post('', $account->access_token, ['batch' => json_encode($calls), 'include_headers' => 'false'])->json();

        $posts = [];
        $problem = null;
        $refused = true;
        foreach ($mediaIds as $i => $id) {
            $body = json_decode((string) ($answers[$i]['body'] ?? ''), true);
            $code = (int) ($body['error']['code'] ?? 0);
            if (in_array($code, self::SIGNED_OUT, true)) {
                throw new ConnectionStopped(mb_substr((string) ($body['error']['message'] ?? 'The access is gone.'), 0, 200));
            }
            if (is_array($body['mentioned_media'] ?? null)) {
                $posts[$id] = ['id' => $id] + $body['mentioned_media'];
            } elseif (isset(self::NOT_FOUND[$code]) && str_contains((string) ($body['error']['message'] ?? ''), self::NOT_FOUND[$code])) {
                $posts[$id] = null;
            } else {
                $problem = mb_substr((string) ($body['error']['message'] ?? 'Instagram gave no answer about a post.'), 0, 200);
                $refused = $refused && self::stopped($code);
                static::logWarning('Instagram gave no answer about a post', ['post' => $id, 'code' => $code, 'error' => $problem]);
            }
        }
        if ($posts === [] && $problem !== null) {
            throw $refused ? new ConnectionStopped($problem) : new InstagramFailed($problem);
        }

        return $posts;
    }

    /**
     * From now on Meta tells our Webhook when someone names the Instagram account of this Page.
     * This call takes only Page fields ("mentions" is refused): any one links the Page to the app,
     * and what is sent is chosen in the Meta app (Webhooks, Instagram, mentions).
     */
    public function subscribe(string $pageId, string $token): void
    {
        $this->post(rawurlencode($pageId).'/subscribed_apps', $token, ['subscribed_fields' => 'feed']);
    }

    public function unsubscribe(string $pageId, string $token): void
    {
        $this->post(rawurlencode($pageId).'/subscribed_apps', $token, ['method' => 'delete']);
    }

    /** The next page's cursor; null at the end. The "next" address itself isn't used: it holds the token. */
    private function next(Response $answer, ?string $current): ?string
    {
        $after = $answer->json('paging.next') ? $answer->json('paging.cursors.after') : null;

        return is_string($after) && $after !== '' && $after !== $current ? $after : null;
    }

    private function token(array $body): string
    {
        $answer = $this->send(fn () => $this->http()->asForm()->post($this->address('oauth/access_token'), $body));
        $token = $answer->json('access_token');
        if (! is_string($token) || $token === '') {
            throw new InstagramFailed('Facebook gave no access.');
        }

        return $token;
    }

    private function get(string $path, string $token, array $query): Response
    {
        $query['appsecret_proof'] = hash_hmac('sha256', $token, Settings::conf()->facebook_app_secret);

        return $this->send(fn () => $this->http()->withToken($token)->get($this->address($path), array_filter($query, fn ($value) => $value !== null)));
    }

    private function post(string $path, string $token, array $body): Response
    {
        $body['appsecret_proof'] = hash_hmac('sha256', $token, Settings::conf()->facebook_app_secret);

        return $this->send(fn () => $this->http()->withToken($token)->asForm()->post($this->address($path), $body));
    }

    /** @param  callable(): Response  $call */
    private function send(callable $call): Response
    {
        try {
            $answer = $call();
        } catch (ConnectionException) {
            // Its own message can hold the address: not passed on.
            throw new InstagramFailed('Instagram did not answer.');
        }
        if ($answer->successful() && is_array($answer->json()) && $answer->json('error') === null) {
            return $answer;
        }
        $code = (int) $answer->json('error.code');
        $message = mb_substr((string) ($answer->json('error.message') ?: 'Instagram answered with an error ('.$answer->status().').'), 0, 200);

        throw self::stopped($code) ? new ConnectionStopped($message) : new InstagramFailed($message);
    }

    /** Whether the token or a permission is gone. 200 to 299: a permission was taken away. */
    private static function stopped(int $code): bool
    {
        return in_array($code, self::STOPPED, true) || ($code >= 200 && $code < 300);
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()->connectTimeout(5)->timeout(20)->withoutRedirecting();
    }

    private function address(string $path): string
    {
        return self::GRAPH.Settings::conf()->graph_version.'/'.$path;
    }
}
