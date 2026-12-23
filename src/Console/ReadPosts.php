<?php

namespace Iquesters\SocialEngagement\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Iquesters\Foundation\Support\Deploying;
use Iquesters\SocialEngagement\Support\Reader;
use Iquesters\SocialEngagement\Support\Settings;

/**
 * Reads new Instagram posts into the galleries. Laravel's scheduler asks every five minutes; it
 * reads once every read_minutes (Modules > Settings > social-engagement).
 *
 *     php artisan social-engagement:read --now
 */
class ReadPosts extends Command
{
    private const LAST = 'social-engagement.last-read';

    protected $signature = 'social-engagement:read {--now : Also when it isn\'t time yet}';

    protected $description = 'Read new Instagram posts into the galleries';

    public function handle(Reader $reader): int
    {
        if (! Settings::on()) {
            $this->info('Instagram galleries are off (setting enabled).');

            return self::SUCCESS;
        }
        // A minute less: the scheduler's own small delays don't skip a turn.
        $wait = max(60, (int) Settings::conf()->read_minutes * 60 - 60);
        if ($this->option('now')) {
            Cache::put(self::LAST, true, $wait);
        } elseif (! Cache::add(self::LAST, true, $wait)) {
            return self::SUCCESS;
        }
        $counts = Deploying::work('reading Instagram posts', fn () => $reader->read());
        $this->info("Read {$counts['accounts']} account(s): {$counts['posts']} matching post(s), {$counts['new']} new, {$counts['gone']} deleted.");

        return self::SUCCESS;
    }
}
