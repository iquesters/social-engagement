<?php

namespace Iquesters\SocialEngagement\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Iquesters\Event\Models\Event;
use Iquesters\Foundation\Support\MasterList;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\Support\OrganisationProfile;
use Iquesters\SocialEngagement\Models\SocialGallery;
use Iquesters\SocialEngagement\Models\SocialHashtag;
use Iquesters\SocialEngagement\Models\SocialPost;
use Iquesters\SocialEngagement\Models\SocialPostPlacement;
use Iquesters\SocialEngagement\Models\SocialPostReport;

/** The gallery as visitors see it, for the website and the app. Null: this page has no gallery. */
final class PublicGallery
{
    public const PER_PAGE = 12;

    /** The newest photos, on the screen in the hall: everyone sees theirs again soon. */
    public const ON_SCREEN = 40;

    public static function ofEvent(?Authenticatable $viewer, string $uid, int $page = 1): ?array
    {
        $event = Settings::on() ? EventSubject::visible($viewer, $uid) : null;
        $gallery = $event ? self::settings((int) $event->organisation_id) : null;
        if (! $gallery) {
            return null;
        }

        return self::page(self::hashtags($event), $page, self::howTo($gallery, $event));
    }

    /** Whether the event's organisation shows a gallery. */
    public static function isOn(Event $event): bool
    {
        return Settings::on() && self::settings((int) $event->organisation_id) !== null;
    }

    /**
     * The event's newest photos for its screen in the hall. Who has the screen's address sees them, also
     * of a members-only event.
     *
     * @return array{how_to: ?string, photos: list<array<string, mixed>>}
     */
    public static function ofScreen(Event $event): array
    {
        $load = fn () => self::shown(self::hashtags($event))->whereNull('missing_since')->whereNotNull('media_url')
            ->orderByDesc('posted_at')->orderByDesc('id')->limit(self::ON_SCREEN)->get();
        $posts = $load();
        if (app(Reader::class)->check($posts)) {
            $posts = $load();
        }
        $gallery = self::settings((int) $event->organisation_id);

        return [
            'how_to' => $gallery ? self::howTo($gallery, $event)['text'] ?? null : null,
            'photos' => $posts->map(fn (SocialPost $post) => Arr::only(self::card($post), ['uid', 'media_url', 'type', 'username', 'likes', 'comments']))->all(),
        ];
    }

    /** The posts of all its events that anyone may see. */
    public static function ofOrganisation(string $uid, int $page = 1): ?array
    {
        $organisation = Settings::on() ? Organisation::query()->where('uid', $uid)->first() : null;
        if (! $organisation || ! OrganisationProfile::isPublic($organisation) || ! self::settings((int) $organisation->id)) {
            return null;
        }

        return self::page(SocialHashtag::query()->where('subject_type', EventSubject::TYPE)->whereIn('subject_uid', EventSubject::publicUids((int) $organisation->id)), $page, null);
    }

    /** A post someone may report: one that shows somewhere now. */
    public static function post(string $uid): ?SocialPost
    {
        return SocialPost::query()->where('uid', $uid)->whereNull('missing_since')->whereHas('placements', fn (Builder $q) => $q->where('status', SocialPostPlacement::SHOWN))->first();
    }

    private static function settings(int $organisationId): ?SocialGallery
    {
        $gallery = SocialGallery::for($organisationId);

        return $gallery?->active ? $gallery : null;
    }

    /** @return Builder<SocialHashtag> the event's hashtags, also earlier ones */
    private static function hashtags(Event $event): Builder
    {
        return SocialHashtag::query()->where('subject_type', EventSubject::TYPE)->where('subject_uid', $event->uid);
    }

    /**
     * @param  Builder<SocialHashtag>  $hashtags
     * @return Builder<SocialPost>
     */
    private static function shown(Builder $hashtags): Builder
    {
        return SocialPost::query()
            ->whereHas('placements', fn (Builder $q) => $q->where('status', SocialPostPlacement::SHOWN)->whereIn('hashtag_id', $hashtags->select('id')));
    }

    /** @param  Builder<SocialHashtag>  $hashtags */
    private static function page(Builder $hashtags, int $page, ?array $howTo): ?array
    {
        $shown = fn () => self::shown($hashtags);
        $load = fn () => $shown()->whereNull('missing_since')
            ->orderByDesc('posted_at')->orderByDesc('id')->paginate(self::PER_PAGE, ['*'], 'page', $page);
        $posts = $load();
        if (app(Reader::class)->check($posts->getCollection()->concat($shown()->whereNotNull('missing_since')->whereNull('gone_at')->oldest('missing_since')->limit(self::PER_PAGE)->get()))) {
            $posts = $load();
        }
        if ($posts->total() === 0 && ! $howTo) {
            return null;
        }

        return [
            'how_to' => $howTo,
            'posts' => array_map(self::card(...), $posts->items()),
            'total' => $posts->total(),
            'page' => $posts->currentPage(),
            'last_page' => $posts->lastPage(),
            'report_reasons' => MasterList::options(SocialPostReport::REASON_LIST),
            // When a post of this gallery was last read on Instagram.
            'fetched_at' => Carbon::make($shown()->whereNull('missing_since')->max('last_seen_at'))?->toIso8601ZuluString(),
        ];
    }

    private static function card(SocialPost $post): array
    {
        return [
            'uid' => $post->uid,
            'url' => $post->permalink,
            // Instagram's own address; it may stop working, then the tile shows the text and the link.
            'media_url' => $post->media_url,
            'type' => ['VIDEO' => 'video', 'CAROUSEL_ALBUM' => 'album'][$post->media_type] ?? 'image',
            'source' => 'instagram',
            'username' => $post->username,
            'caption' => mb_substr((string) $post->caption, 0, 300),
            'likes' => $post->like_count,
            'comments' => $post->comments_count,
            'posted_at' => $post->posted_at?->toIso8601ZuluString(),
            'fetched_at' => $post->last_seen_at?->toIso8601ZuluString(),
        ];
    }

    /** Null: no new posts. A cancelled event keeps its posts, and asks for no new ones. */
    private static function howTo(SocialGallery $gallery, Event $event): ?array
    {
        $hashtag = self::hashtags($event)->where('status', SocialHashtag::CURRENT)->where('active_until', '>', now())->first();
        if (! $hashtag || $event->status !== Event::STATUS_PUBLISHED || ! Settings::canRead()) {
            return null;
        }
        $platform = Settings::platformHandle();

        return [
            'hashtag' => '#'.$hashtag->tag,
            'organiser' => $gallery->handle ? '@'.$gallery->handle : null,
            'platform' => $platform !== '' ? '@'.$platform : null,
            'text' => 'Post on Instagram with '.($platform !== '' ? "@{$platform} " : '').($gallery->handle ? "@{$gallery->handle} " : '')."#{$hashtag->tag} and your photo shows here.",
        ];
    }
}
