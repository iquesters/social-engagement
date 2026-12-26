<?php

namespace Iquesters\SocialEngagement\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Iquesters\Foundation\System\Traits\Loggable;
use Iquesters\SocialEngagement\Models\SocialPost;
use Iquesters\SocialEngagement\Support\Hashtags;
use Iquesters\SocialEngagement\Support\Settings;

/**
 * Deletes posts post_keep_days after they were posted on Instagram (Modules > Settings >
 * social-engagement; 0: never), with where they showed and their reports. One whose event's
 * hashtag still works stays. Hashtags are brought up to date first: those past their time end.
 */
class PrunePosts extends Command
{
    use Loggable;

    protected $signature = 'social-engagement:prune {--dry-run : Count the posts without deleting them}';

    protected $description = 'Delete Instagram posts older than the setting post_keep_days says';

    public function handle(): int
    {
        if (Settings::on() && ! $this->option('dry-run')) {
            Hashtags::refresh();
        }
        $days = (int) Settings::conf()->post_keep_days;
        if ($days <= 0) {
            $this->info('Posts are kept (post_keep_days is 0).');

            return self::SUCCESS;
        }
        $old = SocialPost::query()->whereRaw('coalesce(posted_at, created_at) < ?', [now()->subDays($days)])
            ->whereDoesntHave('placements.hashtag', fn (Builder $q) => $q->whereNotNull('tag_in_use')->where('active_until', '>', now()));
        if ($this->option('dry-run')) {
            $this->info("Would delete {$old->count()} post(s) older than {$days} days.");

            return self::SUCCESS;
        }
        if ($deleted = $old->delete()) {
            static::logInfo('Deleted old Instagram posts', ['posts' => $deleted, 'days' => $days]);
        }
        $this->info("Deleted {$deleted} post(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
