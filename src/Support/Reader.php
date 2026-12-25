<?php

namespace Iquesters\SocialEngagement\Support;

use Illuminate\Database\Eloquent\Builder;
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
 *   - the platform's, where the setting platform_tag_required asks for it.
 *
 * Only posts that match are saved. Reading one twice changes nothing: a post and its place are
 * saved once, and what an admin hid stays hidden. Meta doesn't tell when a post is changed or
 * deleted, and its picture's address runs out: so the posts on a page someone opens are asked
 * about again, when the last time is a while ago.
 */
class Reader
{
    use Loggable;

    /** A post on a page someone opens is asked about again after this long (a picture's address works for days). */
    private const CHECK_AFTER_HOURS = 6;

    /** Between two tries, when Instagram doesn't answer. */
    private const TRY_AGAIN_MINUTES = 10;

    /** A post Instagram no longer finds is deleted here once we haven't seen it for this long: one odd answer deletes nothing. */
    private const GONE_AFTER_HOURS = 24;

    public function __construct(private readonly InstagramClient $instagram) {}

    /**
     * Someone named this account in a post.
     *
     * @return bool false: Instagram doesn't find the post (yet)
     *
     * @throws InstagramFailed Instagram didn't answer: try later
     */
    public function mention(string $instagramId, string $mediaId): bool
    {
        $found = true;
        foreach (SocialAccount::query()->where('external_id', $instagramId)->where('status', SocialAccount::CONNECTED)->orderBy('id')->get() as $account) {
            $posts = $this->ask($account, [$mediaId]);
            if ($post = $posts[$mediaId] ?? null) {
                $this->place($post, $account, SocialPost::query()->where('external_id', $mediaId)->first());

                return true;
            }
            $found = $found && ! array_key_exists($mediaId, $posts);
        }

        return $found;
    }

    /**
     * The posts someone is about to see: those not looked at for a while are read again.
     *
     * @param  Collection<int, SocialPost>  $posts
     * @return bool whether anything was read or deleted: load them again
     */
    public function check(Collection $posts): bool
    {
        $due = $posts->filter(fn (SocialPost $post) => (! $post->last_seen_at || $post->last_seen_at->lt(now()->subHours(self::CHECK_AFTER_HOURS)))
            // One visitor asks; the others see what is there.
            && Cache::add('social-engagement.checked.'.$post->id, true, now()->addMinutes(self::TRY_AGAIN_MINUTES)));
        if ($due->isEmpty() || ! $this->instagram->ready()) {
            return false;
        }
        $accounts = SocialAccount::query()->where('status', SocialAccount::CONNECTED)
            ->where(fn (Builder $q) => $q->whereNull('organisation_id')->orWhereIn('id', $due->pluck('account_id')->filter()))->get();
        $platform = $accounts->firstWhere('organisation_id', null);

        $changed = false;
        foreach ($due->groupBy(fn (SocialPost $post) => ($accounts->firstWhere('id', $post->account_id) ?? $platform)?->id ?? 0) as $accountId => $group) {
            if (! $account = $accounts->firstWhere('id', $accountId)) {
                continue; // Nobody is connected any more: the posts stay as they are.
            }
            try {
                $answers = $this->ask($account, $group->pluck('external_id')->all());
            } catch (InstagramFailed) {
                continue; // Noted by ask(); tried again at a later visit.
            }
            foreach ($group as $post) {
                if ($answer = $answers[$post->external_id] ?? null) {
                    $this->place($answer, $account, $post);
                    $changed = true;
                } elseif (array_key_exists($post->external_id, $answers) && (! $post->last_seen_at || $post->last_seen_at->lt(now()->subHours(self::GONE_AFTER_HOURS)))) {
                    // Deleted on Instagram, made private, or our name was taken out.
                    $post->delete();
                    $changed = true;
                }
            }
        }

        return $changed;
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
            static::logWarning('An Instagram connection stopped', ['account' => $account->uid, 'organisation_id' => $account->organisation_id, 'error' => $e->getMessage()]);
            SocialNotifications::connectionStopped($account);

            return [];
        } catch (InstagramFailed $e) {
            $account->update(['last_error' => $e->getMessage(), 'updated_by' => Author::SYSTEM]);
            static::logWarning('Instagram posts were not read', ['account' => $account->uid, 'error' => $e->getMessage()]);

            throw $e;
        }
    }

    /** Saves it where it belongs, and takes it away where its hashtag was taken out. */
    private function place(array $post, SocialAccount $account, ?SocialPost $known): void
    {
        $caption = is_string($post['caption'] ?? null) ? $post['caption'] : '';
        $tags = Caption::hashtags($caption);
        $galleries = SocialGallery::query()->where('active', true)->whereNotNull('handle')->get()->keyBy('organisation_id');
        $matches = SocialHashtag::query()->whereIn('tag_in_use', $tags)->where('active_until', '>', now())->whereIn('organisation_id', $galleries->keys())->get()
            ->filter(fn (SocialHashtag $hashtag) => self::belongs($caption, (string) $galleries->get($hashtag->organisation_id)?->handle));
        $link = self::address($post['permalink'] ?? null, 'instagram.com');
        if (! $link || (! $known && $matches->isEmpty())) {
            return;
        }

        DB::transaction(function () use ($post, $account, $known, $caption, $tags, $matches, $galleries, $link) {
            $saved = SocialPost::query()->updateOrCreate(['external_id' => (string) $post['id']], [
                'account_id' => $account->id,
                'permalink' => $link,
                'media_type' => mb_substr(is_string($post['media_type'] ?? null) ? $post['media_type'] : 'IMAGE', 0, 32),
                'media_url' => self::address($post['media_url'] ?? null),
                'username' => Caption::handle(is_string($post['username'] ?? null) ? $post['username'] : null),
                'caption' => $caption,
                // Left out by Instagram when the person hides their likes.
                'like_count' => isset($post['like_count']) ? max(0, (int) $post['like_count']) : null,
                'comments_count' => isset($post['comments_count']) ? max(0, (int) $post['comments_count']) : null,
                'posted_at' => self::time($post['timestamp'] ?? null),
                'last_seen_at' => now(),
                'updated_by' => Author::SYSTEM,
            ] + ($known ? [] : Author::system()));

            if ($known) {
                // The hashtag was taken out of the text: the person took the post back.
                SocialPostPlacement::query()->where('post_id', $saved->id)->whereIn('status', [SocialPostPlacement::SHOWN, SocialPostPlacement::WAITING])
                    ->whereIn('hashtag_id', SocialHashtag::query()->whereNotIn('tag', $tags)->select('id'))->delete();
            }
            foreach ($matches as $hashtag) {
                SocialPostPlacement::query()->firstOrCreate(['post_id' => $saved->id, 'hashtag_id' => $hashtag->id], [
                    'organisation_id' => $hashtag->organisation_id,
                    'status' => $galleries->get($hashtag->organisation_id)->approve_first ? SocialPostPlacement::WAITING : SocialPostPlacement::SHOWN,
                ] + Author::system());
            }
            if ($saved->placements()->doesntExist()) {
                $saved->delete();
            }
        });
    }

    private static function belongs(string $caption, string $organiser): bool
    {
        return Caption::names($caption, $organiser)
            && (! Settings::platformTagRequired() || Caption::names($caption, Settings::platformHandle()));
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
