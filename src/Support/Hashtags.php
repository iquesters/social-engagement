<?php

namespace Iquesters\SocialEngagement\Support;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Iquesters\Event\Models\Event;
use Iquesters\Foundation\Activity\ActivityLog;
use Iquesters\Foundation\Support\Author;
use Iquesters\SocialEngagement\Models\SocialGallery;
use Iquesters\SocialEngagement\Models\SocialHashtag;

/**
 * One hashtag for each event, made from its title and year. Two events never share one while both
 * are in use (social_hashtags.tag_in_use is unique). A changed hashtag keeps working beside the new
 * one: people may have posted with it already.
 */
final class Hashtags
{
    public const MAX = 60;

    /** Words of a title that say nothing. */
    private const SMALL = ['the', 'a', 'an', 'of', 'and', 'for', 'at', 'in', 'on', 'to', 'with'];

    /** From what was typed to what is saved: lower case, without #. Null: Instagram wouldn't take it. */
    public static function normalise(?string $typed): ?string
    {
        $tag = mb_strtolower(preg_replace('/^[#＃]+/u', '', trim((string) $typed)) ?? '');

        // Letters, numbers and _, and at least one that isn't a number.
        return preg_match('/^[\p{L}\p{M}\p{N}_]{3,'.self::MAX.'}$/Du', $tag) && preg_match('/\p{L}/u', $tag) ? $tag : null;
    }

    /** The hashtags of every active event of the organisations with a gallery; those past their time end. */
    public static function refresh(): void
    {
        foreach (SocialGallery::query()->where('active', true)->pluck('organisation_id') as $organisationId) {
            self::refreshFor((int) $organisationId);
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

    /** The event's hashtag: the one it has, else a new one. Its end follows the event's. */
    public static function ensure(Event $event): SocialHashtag
    {
        $until = EventSubject::activeUntil($event);
        $rows = SocialHashtag::query()->where('subject_type', EventSubject::TYPE)->where('subject_uid', $event->uid)->get();
        $inUse = $rows->whereNotNull('tag_in_use');
        foreach ($inUse as $row) {
            if (! $row->active_until?->equalTo($until)) {
                $row->update(['active_until' => $until, 'updated_by' => Author::SYSTEM]);
            }
        }
        if ($current = $inUse->firstWhere('status', SocialHashtag::CURRENT)) {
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

    /** The organisers' own choice. The one before keeps counting until it ends. */
    public static function change(SocialHashtag $hashtag, string $typed): SocialHashtag
    {
        $tag = self::normalise($typed) ?? throw ValidationException::withMessages(['tag' => 'Use 3 to '.self::MAX.' letters and numbers, with at least one letter and no spaces.']);

        try {
            return DB::transaction(function () use ($hashtag, $tag) {
                $hashtag = SocialHashtag::query()->lockForUpdate()->findOrFail($hashtag->id);
                if ($hashtag->status !== SocialHashtag::CURRENT) {
                    throw ValidationException::withMessages(['tag' => 'This hashtag was replaced or has ended. Open the list again.']);
                }
                if ($tag === $hashtag->tag) {
                    return $hashtag;
                }
                $hashtag->update(['status' => SocialHashtag::OLD]);
                // Back to one this event had: the same row, so its posts stay with it.
                $own = SocialHashtag::query()->where('tag_in_use', $tag)->where('subject_type', $hashtag->subject_type)->where('subject_uid', $hashtag->subject_uid)->first();
                $own?->update(['status' => SocialHashtag::CURRENT]);
                $new = $own ?? SocialHashtag::create([
                    'organisation_id' => $hashtag->organisation_id,
                    'subject_type' => $hashtag->subject_type,
                    'subject_uid' => $hashtag->subject_uid,
                    'tag' => $tag,
                    'tag_in_use' => $tag,
                    'status' => SocialHashtag::CURRENT,
                    'active_until' => $hashtag->active_until,
                ]);
                ActivityLog::recordChange('social-engagement.hashtag_changed', $new, ['tag' => [$hashtag->tag, $tag]]);

                return $new;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['tag' => 'Another event already uses #'.$tag.'. Try adding your organisation\'s name or the year.']);
        }
    }
}
