<?php

namespace Iquesters\SocialEngagement\Support;

use Illuminate\Support\Facades\DB;
use Iquesters\Foundation\Activity\ActivityLog;
use Iquesters\SocialEngagement\Models\SocialPost;
use Iquesters\SocialEngagement\Models\SocialPostPlacement;
use Iquesters\SocialEngagement\Models\SocialPostReport;

/** Showing and hiding posts, and "Report or remove". */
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
            $placement->update(['status' => $status]);
            $handled = 0;
            foreach ($placement->reports()->where('status', SocialPostReport::OPEN)->get() as $report) {
                $report->update(['status' => $reports, 'handled_at' => now()]);
                $handled++;
            }
            if ($handled && $status === SocialPostPlacement::SHOWN) {
                $placement->post->update(['checked_at' => now()]);
            }
            ActivityLog::record('social-engagement.'.$action, $placement, ['reports' => $handled]);
        });
    }

    /**
     * Hidden at once, everywhere, until an admin has looked. When they kept it once, a later report
     * only tells them: otherwise anyone could keep a post away by reporting it again and again.
     */
    public static function report(SocialPost $post, string $reason, ?string $note, ?int $userId): void
    {
        $told = DB::transaction(function () use ($post, $reason, $note, $userId) {
            $told = [];
            foreach ($post->placements()->where('status', SocialPostPlacement::SHOWN)->lockForUpdate()->get() as $placement) {
                $first = ! $placement->reports()->where('status', SocialPostReport::OPEN)->exists();
                $placement->reports()->create(['user_id' => $userId, 'reason' => $reason, 'note' => $note, 'status' => SocialPostReport::OPEN]);
                if (! $post->checked_at) {
                    $placement->update(['status' => SocialPostPlacement::REPORTED]);
                }
                ActivityLog::record('social-engagement.post_reported', $placement, ['reason' => $reason]);
                if ($first) {
                    $told[] = $placement;
                }
            }

            return $told;
        });
        array_map(SocialNotifications::postReported(...), $told);
    }
}
