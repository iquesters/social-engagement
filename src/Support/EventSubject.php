<?php

namespace Iquesters\SocialEngagement\Support;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Iquesters\Event\Models\Event;
use Iquesters\Event\Support\EventScreens;
use Iquesters\Event\Support\PublicEvents;
use Iquesters\SocialEngagement\Models\SocialHashtag;

/** Events, when iquesters/event is installed: what a hashtag is for. Without it the module has nothing to show. */
final class EventSubject
{
    public const TYPE = 'event';

    public static function available(): bool
    {
        return class_exists(Event::class);
    }

    /** The event, when this person may see it. */
    public static function visible(?Authenticatable $viewer, string $uid): ?Event
    {
        return self::available() ? PublicEvents::find($viewer, $uid) : null;
    }

    /** The event whose screen in the hall has this key (event module, "Screens"). */
    public static function ofScreen(string $key): ?Event
    {
        return self::available() ? app(EventScreens::class)->byKey($key) : null;
    }

    /** The address of the event's photo screen; null: it has no screen. */
    public static function screenUrl(Event $event): ?string
    {
        $screens = app(EventScreens::class);

        return $event->status !== Event::STATUS_DRAFT && $screens->isOn($event) ? route('social-engagement.screen', $screens->key($event)) : null;
    }

    /** "dark" or "light", as chosen for the event's screen. */
    public static function screenTheme(Event $event): string
    {
        return app(EventScreens::class)->settings($event)['theme'];
    }

    /** @return Collection<int, Event> the organisation's published events whose hashtag still works */
    public static function active(int $organisationId): Collection
    {
        if (! self::available()) {
            return collect();
        }
        $days = (int) Settings::conf()->hashtag_days_after_event;

        return Event::query()->with('organisation')->where('organisation_id', $organisationId)->where('status', Event::STATUS_PUBLISHED)
            // An event without an end is over some hours after its start: a day more here, then asked exactly.
            ->where(fn ($q) => $q->where('ends_at', '>=', now()->subDays($days))
                ->orWhere(fn ($q) => $q->whereNull('ends_at')->where('starts_at', '>=', now()->subDays($days + 1))))
            ->get()->filter(fn (Event $event) => self::activeUntil($event)->isFuture())->values();
    }

    /**
     * @param  list<string>  $uids
     * @return Collection<int, Event> those that still exist
     */
    public static function ofUids(array $uids): Collection
    {
        return self::available() ? Event::query()->whereIn('uid', $uids)->get() : collect();
    }

    /** When the event's hashtag stops working. */
    public static function activeUntil(Event $event): CarbonInterface
    {
        return $event->overAt()->copy()->utc()->startOfSecond()->addDays((int) Settings::conf()->hashtag_days_after_event);
    }

    /** @return array<int, string> the uids of the organisation's events anyone may see */
    public static function publicUids(int $organisationId): array
    {
        return self::available() ? PublicEvents::visibleTo(null)->where('organisation_id', $organisationId)->pluck('uid')->all() : [];
    }

    /**
     * @param  iterable<SocialHashtag>  $hashtags
     * @return array<string, string> uid => title
     */
    public static function titles(iterable $hashtags): array
    {
        $uids = collect($hashtags)->where('subject_type', self::TYPE)->pluck('subject_uid')->unique();

        return self::available() && $uids->isNotEmpty() ? Event::query()->whereIn('uid', $uids)->pluck('title', 'uid')->all() : [];
    }
}
