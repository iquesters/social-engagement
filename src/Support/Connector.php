<?php

namespace Iquesters\SocialEngagement\Support;

use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Iquesters\Foundation\Activity\ActivityLog;
use Iquesters\SocialEngagement\Instagram\InstagramClient;
use Iquesters\SocialEngagement\Instagram\InstagramFailed;
use Iquesters\SocialEngagement\Models\SocialAccount;
use Iquesters\SocialEngagement\Models\SocialGallery;

/**
 * "Connect Instagram": the admin goes to Facebook's page, allows it there, and comes back with a
 * code that works once. The account they manage must be the one named in the settings. Optional
 * for an organisation while posts name the platform's account too.
 */
class Connector
{
    private const SESSION = 'social_engagement.connect';

    private const MINUTES = 15;

    public function __construct(private readonly InstagramClient $instagram) {}

    /** The Instagram name an account must have: the organisation's, or (null) the platform's. */
    public static function handle(?int $organisationId): string
    {
        return $organisationId === null ? Settings::platformHandle() : (string) SocialGallery::for($organisationId)?->handle;
    }

    /** Facebook's address. What comes back must carry the same secret, in the same person's session. */
    public function start(Session $session, ?int $organisationId, int $userId): string
    {
        $state = Str::random(40);
        $session->put(self::SESSION, ['state' => $state, 'organisation' => $organisationId, 'user' => $userId, 'until' => now()->addMinutes(self::MINUTES)->getTimestamp()]);

        return $this->instagram->loginUrl($state, self::returnTo());
    }

    /**
     * Whom the answer is for: works once.
     *
     * @return array{organisation: ?int}|null null: not started here, or too long ago
     */
    public function started(Session $session, string $state, int $userId): ?array
    {
        $kept = $session->pull(self::SESSION);

        return is_array($kept) && $state !== '' && hash_equals((string) $kept['state'], $state) && $kept['user'] === $userId && $kept['until'] >= now()->getTimestamp()
            ? ['organisation' => $kept['organisation']] : null;
    }

    /** @throws InstagramFailed with words for the admin */
    public function finish(string $code, ?int $organisationId): SocialAccount
    {
        $accounts = $this->instagram->accounts($code, self::returnTo());
        if ($accounts === []) {
            throw new InstagramFailed('We found no Instagram business or creator account linked to a Facebook Page you manage. Switch the account to business or creator, link it to your Page, and connect again.');
        }
        $handle = self::handle($organisationId);
        $match = collect($accounts)->first(fn (array $account) => $handle !== '' && strtolower($account['username']) === $handle);
        if (! $match) {
            throw new InstagramFailed('You gave access to @'.implode(', @', array_slice(array_column($accounts, 'username'), 0, 3)).', but your Instagram name here is @'.$handle.'. Change the name, or connect with the other account.');
        }

        // Before it is saved: without it no post would ever come.
        $this->instagram->subscribe($match['page_id'], $match['access_token']);

        return DB::transaction(function () use ($match, $organisationId) {
            $account = SocialAccount::query()->where('organisation_id', $organisationId)->lockForUpdate()->first() ?? new SocialAccount(['organisation_id' => $organisationId]);
            $account->fill($match + ['status' => SocialAccount::CONNECTED, 'last_error' => null, 'last_read_at' => null])->save();
            ActivityLog::record('social-engagement.connected', $account, ['account' => $match['username']], $organisationId);

            return $account;
        });
    }

    /** The access is deleted here. Posts already in the gallery stay. */
    public function disconnect(?int $organisationId): void
    {
        $accounts = SocialAccount::query()->where('organisation_id', $organisationId)->get();
        DB::transaction(function () use ($accounts, $organisationId) {
            foreach ($accounts as $account) {
                ActivityLog::record('social-engagement.disconnected', $account, ['account' => $account->username], $organisationId);
                $account->delete();
            }
        });
        foreach ($accounts as $account) {
            if (SocialAccount::query()->where('page_id', $account->page_id)->doesntExist()) {
                try {
                    $this->instagram->unsubscribe($account->page_id, $account->access_token);
                } catch (InstagramFailed) {
                    // Then Meta's messages about it are left unread: no account is connected.
                }
            }
        }
    }

    /** The address to enter in the Meta app too ("Valid OAuth redirect URIs"). */
    public static function returnTo(): string
    {
        return route('social-engagement.connect.callback');
    }
}
