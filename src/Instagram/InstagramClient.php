<?php

namespace Iquesters\SocialEngagement\Instagram;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Iquesters\SocialEngagement\Models\SocialAccount;
use Iquesters\SocialEngagement\Support\Settings;

/**
 * The Instagram API with Facebook Login: connecting an account, and the posts that tag it.
 * It only reads, so every call is safe to repeat. The account must be a business or creator
 * one, linked to a Facebook Page. Tokens and the app secret go in the request's header or
 * body, never in an address, so no log can hold them.
 */
class InstagramClient
{
    private const GRAPH = 'https://graph.facebook.com/';

    /** To list the person's Pages, and read the posts that tag the account. */
    private const SCOPES = ['pages_show_list', 'pages_read_engagement', 'instagram_basic', 'instagram_manage_comments'];

    private const POST_FIELDS = 'id,caption,media_type,media_url,permalink,timestamp,like_count,comments_count,username';

    private const PAGE_FIELDS = 'id,access_token,instagram_business_account{id,username}';

    private const PER_PAGE = 50;

    /** Graph error codes: the token or a permission is gone. */
    private const STOPPED = [10, 102, 190];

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
     * The posts that tag this account.
     *
     * @return array{posts: list<array<string, mixed>>, complete: bool} complete: the list was read to its end
     */
    public function tagged(SocialAccount $account, int $pages): array
    {
        $posts = [];
        $after = null;
        for ($page = 0; $page < $pages; $page++) {
            $answer = $this->get(rawurlencode($account->external_id).'/tags', $account->access_token, ['fields' => self::POST_FIELDS, 'limit' => self::PER_PAGE, 'after' => $after]);
            if (! is_array($answer->json('data'))) {
                throw new InstagramFailed('Instagram gave no list of posts.');
            }
            array_push($posts, ...array_values(array_filter($answer->json('data'), 'is_array')));
            if (($after = $this->next($answer, $after)) === null) {
                return ['posts' => $posts, 'complete' => true];
            }
        }

        return ['posts' => $posts, 'complete' => false];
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

        // 200 to 299: a permission was taken away.
        throw in_array($code, self::STOPPED, true) || ($code >= 200 && $code < 300) ? new ConnectionStopped($message) : new InstagramFailed($message);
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
