<?php

namespace Iquesters\SocialEngagement\Support;

use Illuminate\Support\Facades\DB;
use Iquesters\Foundation\Activity\ActivityLog;
use Iquesters\Foundation\Support\Hook;
use Iquesters\SocialEngagement\Models\SocialPost;
use Iquesters\SocialEngagement\Models\SocialPostPlacement;
use Iquesters\SocialEngagement\Models\SocialPostReport;

/** Showing and hiding posts, and "Report". */
final class Moderation
{
    public static function show(SocialPostPlacement $placement): void
    {
        self::decide($placement, SocialPostPlacement::SHOWN, SocialPostReport::KEPT, 'post_shown');
    }

    public static function hide(SocialPostPlacement $placement): void
    {
        self::decide($placement, SocialPostPlacement::HIDDEN, SocialPostReport::REMOVED, 'post_hidden');
    }

    private static function decide(SocialPostPlacement $placement, string $status, string $reports, string $action): void
    {
        DB::transaction(function () use ($placement, $status, $reports, $action) {
            $places = $placement->sameGallery()->lockForUpdate()->get();
            $reported = SocialPostReport::query()->whereIn('placement_id', $places->pluck('id'))->get();
            $open = $reported->where('status', SocialPostReport::OPEN);
            foreach ($open as $report) {
                $report->update(['status' => $reports, 'handled_at' => now()]);
            }
            // Shown although it was reported, also when hiding it closed the report before.
            $checked = $status === SocialPostPlacement::SHOWN && $reported->isNotEmpty() ? ['checked_at' => now()] : [];
            foreach ($places as $place) {
                $place->update(['status' => $status] + $checked);
            }
            $placement->refresh();
            ActivityLog::record('social-engagement.'.$action, $placement, ['reports' => $open->count()]);
        });
    }

    /**
     * Hidden at once, everywhere, until an admin has looked. Where they kept it once, a later report
     * only tells them, until the post's text changes: otherwise anyone could keep a post away by reporting it again and again.
     */
    public static function report(SocialPost $post, string $reason, ?string $note, int $userId): void
    {
        $told = DB::transaction(function () use ($post, $reason, $note, $userId) {
            $told = [];
            foreach ($post->placements()->where('status', SocialPostPlacement::SHOWN)->lockForUpdate()->get() as $placement) {
                $first = ! $placement->reports()->where('status', SocialPostReport::OPEN)->exists();
                $placement->reports()->create(['user_id' => $userId, 'reason' => $reason, 'note' => $note, 'status' => SocialPostReport::OPEN]);
                if ($hides = ! $placement->checked_at) {
                    $placement->update(['status' => SocialPostPlacement::REPORTED]);
                }
                ActivityLog::record('social-engagement.post_reported', $placement, ['reason' => $reason]);
                if ($hides || $first) {
                    $told[] = $placement;
                }
            }

            return $told;
        });
        array_map(fn (SocialPostPlacement $placement) => Hook::fire('social-engagement.post.reported', $placement), $told);
    }
}
