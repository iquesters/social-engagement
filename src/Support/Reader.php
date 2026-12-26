<?php

namespace Iquesters\SocialEngagement\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Iquesters\Foundation\Support\Author;
use Iquesters\Foundation\System\Traits\Loggable;
use Iquesters\SocialEngagement\Instagram\ConnectionStopped;
use Iquesters\SocialEngagement\Instagram\InstagramClient;
use Iquesters\SocialEngagement\Instagram\InstagramFailed;
use Iquesters\SocialEngagement\Models\SocialAccount;
use Iquesters\SocialEngagement\Models\SocialGallery;
use Iquesters\SocialEngagement\Models\SocialHashtag;
use Iquesters\SocialEngagement\Models\SocialPost;
use Iquesters\SocialEngagement\Models\SocialPostPlacement;

/**
 * Puts a post into its event's gallery, once Meta told us about it (Webhook). A post belongs there
 * when its text has:
 *   - the event's hashtag;
 *   - the organiser's Instagram name;
 *   - the platform's.
 *
 * Only posts that match are saved. Reading one twice changes nothing: a post and its place are
 * saved once, and what an admin hid stays hidden. Meta doesn't tell when a post is changed or
 * deleted, and its picture's address runs out: so the posts on a page someone opens are asked
 * about again, when the last time is a while ago.
 */
class Reader
{
    use Loggable;

    /** Between two tries, when Instagram doesn't answer. */
    private const TRY_AGAIN_MINUTES = 10;

    /** A post Instagram no longer finds is off the page at once, and asked about once more after this long. */
    private const MISSING_AGAIN_HOURS = 24;

    public function __construct(private readonly InstagramClient $instagram) {}

    /**
     * Someone named this account in a post.
     *
     * @return bool false: Instagram doesn't find the post (yet), or someone has to connect again first
     *
     * @throws InstagramFailed Instagram didn't answer: try later
     */
    public function mention(string $instagramId, string $mediaId): bool
    {
        $account = SocialAccount::query()->where('external_id', $instagramId)->first();
        if (! $account) {
            return true; // Disconnected meanwhile: nothing to read any more.
        }
        $posts = $account->status === SocialAccount::CONNECTED ? $this->ask($account, [$mediaId]) : [];
        if (! $post = $posts[$mediaId] ?? null) {
            return false;
        }
        $this->place($post, SocialPost::query()->where('external_id', $mediaId)->first());

        return true;
    }

    /**
     * The posts someone is about to see: those not looked at for a while are read again.
     *
     * @param  Collection<int, SocialPost>  $posts
     * @return bool whether anything was read, or no longer found: load them again
     */
    public function check(Collection $posts): bool
    {
        // One visitor asks; the others see what is there.
        $due = $posts->filter(fn (SocialPost $post) => self::due($post)
            && Cache::add('social-engagement.checked.'.$post->id, true, now()->addMinutes(self::TRY_AGAIN_MINUTES)));
        try {
            return $this->fetch($due);
        } catch (InstagramFailed) {
            return false; // Noted by ask(); tried again at a later visit.
        }
    }

    /**
     * Asks Instagram about these posts now, in one call.
     *
     * @param  Collection<int, SocialPost>  $posts  at most 50
     * @return bool whether anything was read, or no longer found
     *
     * @throws InstagramFailed Instagram didn't answer: try later
     */
    public function fetch(Collection $posts): bool
    {
        $account = SocialAccount::query()->where('status', SocialAccount::CONNECTED)->first();
        if (! $account || ! $this->instagram->ready()) {
            return false; // Nobody is connected: the posts stay as they are.
        }
        // Instagram finds only posts that name the account: one from under an earlier name is left alone.
        // By the name in the settings, as in belongs(): the saved one is of when it was connected.
        $handle = Settings::platformHandle();
        $posts = $posts->filter(fn (SocialPost $post) => $post->gone_at || Caption::names($post->caption, $handle));
        if ($posts->isEmpty()) {
            return false;
        }
        $answers = $this->ask($account, $posts->pluck('external_id')->all());

        $changed = false;
        foreach ($posts as $post) {
            if ($answer = $answers[$post->external_id] ?? null) {
                $this->place($answer, $post);
                $changed = true;
            } elseif (array_key_exists($post->external_id, $answers) && (! $post->missing_since || self::due($post))) {
                // Deleted on Instagram, made private, or our name was taken out.
                // The second time: what the person wrote and their picture aren't kept either.
                $post->update(($post->missing_since ? ['gone_at' => now(), 'caption' => null, 'media_url' => null] : ['missing_since' => now()]) + ['updated_by' => Author::SYSTEM]);
                $changed = true;
            }
        }

        return $changed;
    }

    private static function due(SocialPost $post): bool
    {
        if ($post->missing_since) {
            return ! $post->gone_at && $post->missing_since->lt(now()->subHours(self::MISSING_AGAIN_HOURS));
        }
        $firstDay = ($post->posted_at ?? $post->created_at)?->gt(now()->subDay());
        $conf = Settings::conf();

        return ! $post->last_seen_at || $post->last_seen_at->lt($firstDay ? now()->subHours((int) $conf->check_first_day_hours) : now()->subDays((int) $conf->check_later_days));
    }

    /**
     * @param  list<string>  $mediaIds
     * @return array<string, array<string, mixed>|null> null: Instagram doesn't find it; left out: no answer about it
     *
     * @throws InstagramFailed
     */
    private function ask(SocialAccount $account, array $mediaIds): array
    {
        try {
            $posts = $this->instagram->mentioned($account, $mediaIds);
            $account->update(['last_read_at' => now(), 'last_error' => null, 'updated_by' => Author::SYSTEM]);

            return $posts;
        } catch (ConnectionStopped $e) {
            $account->update(['status' => SocialAccount::BROKEN, 'last_error' => $e->getMessage(), 'updated_by' => Author::SYSTEM]);
            static::logWarning('An Instagram connection stopped', ['account' => $account->uid, 'error' => $e->getMessage()]);
            SocialNotifications::connectionStopped();

            return [];
        } catch (InstagramFailed $e) {
            $account->update(['last_error' => $e->getMessage(), 'updated_by' => Author::SYSTEM]);
            static::logWarning('Instagram posts were not read', ['account' => $account->uid, 'error' => $e->getMessage()]);

            throw $e;
        }
    }

    /** Saves it where it belongs, and takes it away where its hashtag was taken out. */
    private function place(array $post, ?SocialPost $known): void
    {
        $caption = is_string($post['caption'] ?? null) ? $post['caption'] : '';
        $tags = Caption::hashtags($caption);
        $galleries = SocialGallery::query()->where('active', true)->get()->keyBy('organisation_id');
        $matches = SocialHashtag::query()->whereIn('tag_in_use', $tags)->where('active_until', '>', now())->whereIn('organisation_id', $galleries->keys())->get()
            ->filter(fn (SocialHashtag $hashtag) => self::belongs($caption, (string) $galleries->get($hashtag->organisation_id)?->handle));
        $link = self::address($post['permalink'] ?? null, 'instagram.com');
        if (! $link || (! $known && $matches->isEmpty())) {
            return;
        }

        DB::transaction(function () use ($post, $known, $caption, $tags, $matches, $galleries, $link) {
            $saved = SocialPost::query()->updateOrCreate(['external_id' => (string) $post['id']], [
                'permalink' => $link,
                'media_type' => mb_substr(is_string($post['media_type'] ?? null) ? $post['media_type'] : 'IMAGE', 0, 32),
                'media_url' => self::picture($post),
                'username' => Caption::handle(is_string($post['username'] ?? null) ? $post['username'] : null),
                'caption' => $caption,
                // Left out by Instagram when the person hides their likes.
                'like_count' => isset($post['like_count']) ? max(0, (int) $post['like_count']) : null,
                'comments_count' => isset($post['comments_count']) ? max(0, (int) $post['comments_count']) : null,
                'posted_at' => self::time($post['timestamp'] ?? null),
                'last_seen_at' => now(),
                'missing_since' => null,
                'gone_at' => null,
                'updated_by' => Author::SYSTEM,
            ] + ($known ? [] : Author::system()));

            if ($known) {
                // The hashtag was taken out of the text: the person took the post back.
                SocialPostPlacement::query()->where('post_id', $saved->id)->whereIn('status', [SocialPostPlacement::SHOWN, SocialPostPlacement::WAITING])
                    ->whereIn('hashtag_id', SocialHashtag::query()->whereNotIn('tag', $tags)->select('id'))->delete();
                if ($known->caption !== $caption) {
                    // Another text than the one an admin looked at: a report hides it again.
                    SocialPostPlacement::query()->where('post_id', $saved->id)->update(['checked_at' => null, 'updated_by' => Author::SYSTEM]);
                    // Nor the one they approved; also while the gallery is off, for when it is on again.
                    SocialPostPlacement::query()->where('post_id', $saved->id)->where('status', SocialPostPlacement::SHOWN)
                        ->whereIn('organisation_id', SocialGallery::query()->where('approve_first', true)->select('organisation_id'))
                        ->update(['status' => SocialPostPlacement::WAITING, 'updated_by' => Author::SYSTEM]);
                }
            }
            // An event of before had this hashtag: its posts stay there.
            $before = $known ? SocialPostPlacement::query()->where('post_id', $saved->id)->with('hashtag')->get()->pluck('hashtag') : collect();
            foreach ($matches as $hashtag) {
                if ($before->contains(fn (SocialHashtag $had) => $had->tag === $hashtag->tag && $had->subject_uid !== $hashtag->subject_uid)) {
                    continue;
                }
                $place = SocialPostPlacement::query()->firstOrCreate(['post_id' => $saved->id, 'hashtag_id' => $hashtag->id], [
                    'organisation_id' => $hashtag->organisation_id,
                    'status' => $galleries->get($hashtag->organisation_id)->approve_first ? SocialPostPlacement::WAITING : SocialPostPlacement::SHOWN,
                ] + Author::system());
                // Hidden or reported under this event's other hashtag: so here too.
                if ($place->wasRecentlyCreated && $away = $place->sameGallery()->whereKeyNot($place->id)->whereIn('status', [SocialPostPlacement::HIDDEN, SocialPostPlacement::REPORTED])->value('status')) {
                    $place->update(['status' => $away, 'updated_by' => Author::SYSTEM]);
                }
            }
            if ($saved->placements()->doesntExist()) {
                $saved->delete();
            }
        });
    }

    private static function belongs(string $caption, string $organiser): bool
    {
        // The organisation's name only when it gave one.
        return Caption::names($caption, Settings::platformHandle())
            && ($organiser === '' || Caption::names($caption, $organiser));
    }

    /** A video's cover; the first one of several. */
    private static function picture(array $post): ?string
    {
        $first = $post['children']['data'][0] ?? $post;

        return self::address(($first['media_type'] ?? null) === 'VIDEO' ? ($first['thumbnail_url'] ?? null) : ($first['media_url'] ?? $post['media_url'] ?? null));
    }

    /** Only a normal https address (of this site) is ever put on a page. */
    private static function address(mixed $url, ?string $site = null): ?string
    {
        if (! is_string($url) || strlen($url) > ($site ? 500 : 5000) || ! str_starts_with($url, 'https://') || ! ($host = parse_url($url, PHP_URL_HOST))) {
            return null;
        }

        return $site === null || $host === $site || str_ends_with($host, '.'.$site) ? $url : null;
    }

    private static function time(mixed $time): ?Carbon
    {
        try {
            return is_string($time) ? Carbon::parse($time)->utc() : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
