<?php

namespace Iquesters\SocialEngagement\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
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

    public static function ofEvent(?Authenticatable $viewer, string $uid, int $page = 1): ?array
    {
        $event = Settings::on() ? EventSubject::visible($viewer, $uid) : null;
        $gallery = $event ? self::settings((int) $event->organisation_id) : null;
        if (! $gallery) {
            return null;
        }
        $hashtags = SocialHashtag::query()->where('subject_type', EventSubject::TYPE)->where('subject_uid', $event->uid);
        $current = (clone $hashtags)->where('status', SocialHashtag::CURRENT)->where('active_until', '>', now())->first();

        return self::page($hashtags, $page, $current && Settings::canRead() ? self::howTo($gallery, $current) : null);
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

        return $gallery?->active && $gallery->handle ? $gallery : null;
    }

    /** @param  Builder<SocialHashtag>  $hashtags */
    private static function page(Builder $hashtags, int $page, ?array $howTo): ?array
    {
        $shown = fn () => SocialPost::query()
            ->whereHas('placements', fn (Builder $q) => $q->where('status', SocialPostPlacement::SHOWN)->whereIn('hashtag_id', $hashtags->select('id')));
        $load = fn () => $shown()->whereNull('missing_since')
            ->orderByDesc('posted_at')->orderByDesc('id')->paginate(self::PER_PAGE, ['*'], 'page', $page);
        $posts = $load();
        if (app(Reader::class)->check($posts->getCollection()->concat($shown()->whereNotNull('missing_since')->oldest('missing_since')->limit(self::PER_PAGE)->get()))) {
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
            'disclaimer' => self::disclaimer(),
        ];
    }

    private static function card(SocialPost $post): array
    {
        return [
            'uid' => $post->uid,
            'url' => $post->permalink,
            // Instagram's own address; it may stop working, then the tile shows the text and the link.
            'media_url' => $post->media_url,
            'is_video' => $post->media_type === 'VIDEO',
            'username' => $post->username,
            'caption' => mb_substr((string) $post->caption, 0, 300),
            'posted_at' => $post->posted_at?->toIso8601ZuluString(),
        ];
    }

    private static function howTo(SocialGallery $gallery, SocialHashtag $hashtag): array
    {
        $platform = Settings::platformHandle();

        return [
            'hashtag' => '#'.$hashtag->tag,
            'organiser' => '@'.$gallery->handle,
            'platform' => $platform !== '' ? '@'.$platform : null,
            'text' => 'Post on Instagram and write '.($platform !== '' ? "@{$platform} " : '')."@{$gallery->handle} #{$hashtag->tag} in the caption. Your post then shows here and you agree to that by using the hashtag. You can take it back any time: remove the hashtag, or use Report.",
        ];
    }

    private static function disclaimer(): string
    {
        $app = (string) config('app.name');

        return "These are public Instagram posts found by the organiser's hashtag. They belong to the people who made them, and each links to the original on Instagram. {$app} did not make them, and showing one here does not mean that {$app} or the organiser endorses it. {$app} is not connected with Instagram or Meta. Is it your post, or are you in it? Use Report and it is hidden at once.";
    }
}
