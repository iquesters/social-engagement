<?php

namespace Iquesters\SocialEngagement\Support;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Iquesters\Event\Models\Event;
use Iquesters\Foundation\Support\Author;
use Iquesters\SocialEngagement\Models\SocialGallery;
use Iquesters\SocialEngagement\Models\SocialHashtag;

/**
 * One hashtag for each event, made from its title and year. Two events never share one while both
 * are in use (social_hashtags.tag_in_use is unique). It is never changed, also not when the event
 * gets another title: people may have posted with it already.
 */
final class Hashtags
{
    /** Words of a title that say nothing. */
    private const SMALL = ['the', 'a', 'an', 'of', 'and', 'for', 'at', 'in', 'on', 'to', 'with'];

    /** The hashtags of every active event of the organisations with a gallery; those past their time end. */
    public static function refresh(): void
    {
        foreach (SocialGallery::query()->where('active', true)->pluck('organisation_id') as $organisationId) {
            self::refreshFor((int) $organisationId);
        }
        // An event of long ago too: its end can be earlier now (hashtag_days_after_event was lowered).
        $inUse = SocialHashtag::query()->whereNotNull('tag_in_use')->where('subject_type', EventSubject::TYPE)->pluck('subject_uid')->unique();
        foreach (EventSubject::ofUids($inUse->all()) as $event) {
            self::follow($event);
        }
        // Also of organisations that switched the gallery off, and of cancelled or deleted events.
        SocialHashtag::query()->whereNotNull('tag_in_use')->where('active_until', '<', now())
            ->update(['status' => SocialHashtag::ENDED, 'tag_in_use' => null, 'updated_by' => Author::SYSTEM]);
    }

    public static function refreshFor(int $organisationId): void
    {
        foreach (EventSubject::active($organisationId) as $event) {
            self::ensure($event);
        }
    }

    /**
     * The end of the event's hashtags in use follows the event's, also when that is in the past now.
     *
     * @return Collection<int, SocialHashtag> all its hashtags
     */
    public static function follow(Event $event): Collection
    {
        $rows = SocialHashtag::query()->where('subject_type', EventSubject::TYPE)->where('subject_uid', $event->uid)->get();
        foreach ($rows->whereNotNull('tag_in_use') as $row) {
            $until = EventSubject::activeUntil($event);
            if (! $row->active_until?->equalTo($until)) {
                $row->update(['active_until' => $until, 'updated_by' => Author::SYSTEM]);
            }
        }

        return $rows;
    }

    /** The event's hashtag: the one it has, else a new one. */
    public static function ensure(Event $event): SocialHashtag
    {
        $until = EventSubject::activeUntil($event);
        $rows = self::follow($event);
        if ($current = $rows->whereNotNull('tag_in_use')->firstWhere('status', SocialHashtag::CURRENT)) {
            return $current;
        }

        // It had ended, and the event was moved to a later day: the same one again, when it is free.
        $before = $rows->where('status', SocialHashtag::ENDED)->last();
        if ($before && ! SocialHashtag::query()->where('tag_in_use', $before->tag)->exists()) {
            $before->update(['status' => SocialHashtag::CURRENT, 'tag_in_use' => $before->tag, 'active_until' => $until, 'updated_by' => Author::SYSTEM]);

            return $before;
        }
        foreach (self::ideas($event) as $tag) {
            if (! SocialHashtag::query()->where('tag_in_use', $tag)->exists() && ($made = self::take($event, $tag, $until))) {
                return $made;
            }
        }
        throw new \RuntimeException('No free hashtag was found for an event.');
    }

    private static function take(Event $event, string $tag, \DateTimeInterface $until): ?SocialHashtag
    {
        try {
            return SocialHashtag::create([
                'organisation_id' => $event->organisation_id,
                'subject_type' => EventSubject::TYPE,
                'subject_uid' => $event->uid,
                'tag' => $tag,
                'tag_in_use' => $tag,
                'status' => SocialHashtag::CURRENT,
                'active_until' => $until,
            ] + Author::system());
        } catch (UniqueConstraintViolationException) {
            return null; // Taken this very moment: the next idea.
        }
    }

    /** @return list<string> the title and year; with the organisation's initials; with a piece of the event's uid */
    public static function ideas(Event $event): array
    {
        $year = $event->localStart()->format('Y');
        $title = self::squeeze((string) $event->title);
        $title = str_ends_with($title, $year) ? substr($title, 0, -4) : $title;
        $title = preg_match('/[a-z]/', $title) ? $title : 'event'.$title;
        $initials = implode('', array_map(fn (string $word) => $word[0], self::words((string) $event->organisation?->name)));
        $uid = str_replace('-', '', (string) $event->uid);

        return array_values(array_unique([$title.$year, substr($initials, 0, 10).$title.$year, $title.$year.substr($uid, -5), 'event'.$uid]));
    }

    /** Whole words only, and short enough to type. */
    private static function squeeze(string $title): string
    {
        $out = '';
        foreach (self::words($title) as $word) {
            if ($out !== '' && strlen($out.$word) > 28) {
                break;
            }
            $out .= $word;
        }

        return substr($out, 0, 28);
    }

    /** @return list<string> in plain letters, without the small words */
    private static function words(string $text): array
    {
        preg_match_all('/[a-z0-9]+/', str_replace(["'", '’'], '', Str::lower(Str::ascii($text))), $found);

        return array_values(array_diff($found[0], self::SMALL));
    }
}
