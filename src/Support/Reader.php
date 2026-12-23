<?php

namespace Iquesters\SocialEngagement\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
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
 * Reads the posts that tag the connected accounts and puts each into its event's gallery. A post
 * belongs there when it has:
 *   - the event's hashtag, in its text;
 *   - the organiser: tagged on the photo (only their own connected account can tell), or named in the text;
 *   - the platform's account, where the setting platform_tag_required asks for it: tagged, or named in the text.
 *
 * Only posts that match are saved. Reading twice changes nothing: a post and its place are saved
 * once, and what an admin hid stays hidden.
 */
class Reader
{
    use Loggable;

    /** A post is deleted here once complete lists have been without it for this long: one odd answer deletes nothing. */
    private const GONE_AFTER_HOURS = 24;

    public function __construct(private readonly InstagramClient $instagram) {}

    /** @return array{accounts: int, posts: int, new: int, gone: int} */
    public function read(): array
    {
        $counts = ['accounts' => 0, 'posts' => 0, 'new' => 0, 'gone' => 0];
        Hashtags::refresh();
        if (! $this->instagram->ready()) {
            return $counts;
        }
        $started = now()->startOfSecond();
        $galleries = SocialGallery::query()->where('active', true)->whereNotNull('handle')->get()->keyBy('organisation_id');
        $accounts = SocialAccount::query()->where('status', SocialAccount::CONNECTED)
            ->where(fn ($q) => $q->whereNull('organisation_id')->orWhereIn('organisation_id', $galleries->keys()))->orderBy('id')->get();

        $found = [];
        $seenBy = [];
        $complete = [];
        foreach ($accounts as $account) {
            if (($list = $this->list($account)) === null) {
                continue;
            }
            $counts['accounts']++;
            foreach ($list['posts'] as $post) {
                if (is_scalar($post['id'] ?? null) && ($id = (string) $post['id']) !== '') {
                    $found[$id] = $post + ['account_id' => $account->id];
                    $seenBy[$id][(int) $account->organisation_id] = true; // 0: the platform's
                }
            }
            if ($list['complete']) {
                $complete[] = $account->id;
            }
        }

        $hashtags = SocialHashtag::query()->whereNotNull('tag_in_use')->whereIn('organisation_id', $galleries->keys())->get()
            ->toBase()->keyBy('tag_in_use'); // A plain collection: a model collection's only() looks for ids.
        foreach (array_chunk($found, 200, true) as $chunk) {
            $known = SocialPost::query()->whereIn('external_id', array_map('strval', array_keys($chunk)))->get()->keyBy('external_id');
            foreach ($chunk as $id => $post) {
                $new = $this->place($post, $known->get((string) $id), $hashtags, $galleries, $seenBy[$id], $started);
                if ($new !== null) {
                    $counts['posts']++;
                    $counts['new'] += $new;
                }
            }
        }
        $counts['gone'] = $this->deleteGone($complete, $started);

        return $counts;
    }

    /** @return array{posts: list<array<string, mixed>>, complete: bool}|null null: not read this time */
    private function list(SocialAccount $account): ?array
    {
        try {
            $list = $this->instagram->tagged($account, (int) Settings::conf()->read_pages);
            $account->update(['last_read_at' => now(), 'last_error' => null, 'updated_by' => Author::SYSTEM]);

            return $list;
        } catch (ConnectionStopped $e) {
            $account->update(['status' => SocialAccount::BROKEN, 'last_error' => $e->getMessage(), 'updated_by' => Author::SYSTEM]);
            static::logWarning('An Instagram connection stopped', ['account' => $account->uid, 'organisation_id' => $account->organisation_id, 'error' => $e->getMessage()]);
            SocialNotifications::connectionStopped($account);
        } catch (InstagramFailed $e) {
            // Tried again at the next turn.
            $account->update(['last_error' => $e->getMessage(), 'updated_by' => Author::SYSTEM]);
            static::logWarning('Instagram posts were not read', ['account' => $account->uid, 'error' => $e->getMessage()]);
        }

        return null;
    }

    /**
     * @param  Collection<string, SocialHashtag>  $hashtags
     * @param  Collection<int, SocialGallery>  $galleries
     * @param  array<int, true>  $seenBy  organisation id (0: the platform) => its account is tagged
     * @return int|null how many galleries it is new in; null: it isn't ours
     */
    private function place(array $post, ?SocialPost $known, Collection $hashtags, Collection $galleries, array $seenBy, Carbon $now): ?int
    {
        $caption = is_string($post['caption'] ?? null) ? $post['caption'] : '';
        $tags = Caption::hashtags($caption);
        $matches = $hashtags->only($tags)->filter(fn (SocialHashtag $hashtag) => $this->belongs($caption, $hashtag, $galleries, $seenBy));
        $link = self::address($post['permalink'] ?? null, 'instagram.com');
        if (! $link || (! $known && $matches->isEmpty())) {
            return null;
        }

        return DB::transaction(function () use ($post, $known, $caption, $tags, $matches, $galleries, $link, $now) {
            $saved = SocialPost::query()->updateOrCreate(['external_id' => (string) $post['id']], [
                'account_id' => $post['account_id'],
                'permalink' => $link,
                'media_type' => mb_substr(is_string($post['media_type'] ?? null) ? $post['media_type'] : 'IMAGE', 0, 32),
                'media_url' => self::address($post['media_url'] ?? null),
                'username' => Caption::handle(is_string($post['username'] ?? null) ? $post['username'] : null),
                'caption' => $caption,
                // Left out by Instagram when the person hides their likes.
                'like_count' => isset($post['like_count']) ? max(0, (int) $post['like_count']) : null,
                'comments_count' => isset($post['comments_count']) ? max(0, (int) $post['comments_count']) : null,
                'posted_at' => self::time($post['timestamp'] ?? null),
                'last_seen_at' => $now,
                'updated_by' => Author::SYSTEM,
            ] + ($known ? [] : Author::system()));

            if ($known) {
                // The hashtag was taken out of the text: the person took the post back.
                SocialPostPlacement::query()->where('post_id', $saved->id)->whereIn('status', [SocialPostPlacement::SHOWN, SocialPostPlacement::WAITING])
                    ->whereIn('hashtag_id', SocialHashtag::query()->whereNotIn('tag', $tags)->select('id'))->delete();
            }
            $new = 0;
            foreach ($matches as $hashtag) {
                $new += (int) SocialPostPlacement::query()->firstOrCreate(['post_id' => $saved->id, 'hashtag_id' => $hashtag->id], [
                    'organisation_id' => $hashtag->organisation_id,
                    'status' => $galleries->get($hashtag->organisation_id)->approve_first ? SocialPostPlacement::WAITING : SocialPostPlacement::SHOWN,
                ] + Author::system())->wasRecentlyCreated;
            }

            return $new;
        });
    }

    /**
     * @param  Collection<int, SocialGallery>  $galleries
     * @param  array<int, true>  $seenBy
     */
    private function belongs(string $caption, SocialHashtag $hashtag, Collection $galleries, array $seenBy): bool
    {
        $organiser = isset($seenBy[$hashtag->organisation_id]) || Caption::names($caption, (string) $galleries->get($hashtag->organisation_id)?->handle);
        $platform = ! Settings::platformTagRequired() || isset($seenBy[0]) || Caption::names($caption, Settings::platformHandle());

        return $organiser && $platform;
    }

    /** Deleted on Instagram, made private, or no longer tagging us: deleted here too. So are posts that show nowhere. */
    private function deleteGone(array $accountIds, Carbon $started): int
    {
        return SocialPost::query()->whereIn('account_id', $accountIds)->where('last_seen_at', '<', $started->copy()->subHours(self::GONE_AFTER_HOURS))->delete()
            + SocialPost::query()->whereDoesntHave('placements')->delete();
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
