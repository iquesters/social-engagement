<?php

namespace Iquesters\SocialEngagement;

use Illuminate\Console\Scheduling\Schedule;
use Iquesters\Event\Models\Event;
use Iquesters\Event\Support\EventMenus;
use Iquesters\Foundation\Activity\ActivityLog;
use Iquesters\Foundation\Support\MasterList;
use Iquesters\Foundation\System\Providers\BaseServiceProvider;
use Iquesters\Foundation\System\Traits\Loggable;
use Iquesters\SocialEngagement\Console\PrunePosts;
use Iquesters\SocialEngagement\Models\SocialAccount;
use Iquesters\SocialEngagement\Models\SocialGallery;
use Iquesters\SocialEngagement\Models\SocialHashtag;
use Iquesters\SocialEngagement\Models\SocialPostPlacement;
use Iquesters\SocialEngagement\Models\SocialPostReport;
use Iquesters\SocialEngagement\Support\AccountData;
use Iquesters\SocialEngagement\Support\EventSubject;
use Iquesters\SocialEngagement\Support\Hashtags;
use Iquesters\SocialEngagement\Support\PublicGallery;
use Iquesters\SocialEngagement\Support\SocialNotifications;

class SocialEngagementServiceProvider extends BaseServiceProvider
{
    use Loggable;

    /** The words of its statuses and choices, in master data: a super-admin changes them there. */
    public const LISTS = [
        SocialAccount::STATUS_LIST => ['Instagram connection status', SocialAccount::STATUSES],
        SocialHashtag::STATUS_LIST => ['Hashtag status', SocialHashtag::STATUSES],
        SocialPostPlacement::STATUS_LIST => ['Instagram post status', SocialPostPlacement::STATUSES],
        SocialPostReport::STATUS_LIST => ['Post report status', SocialPostReport::STATUSES],
        SocialPostReport::REASON_LIST => ['Why a post is reported', SocialPostReport::REASONS],
    ];

    // Routes, views, migrations, the seeder command, middleware and the conf
    // are auto-detected by BaseServiceProvider.

    public function boot(): void
    {
        parent::boot();

        foreach (self::LISTS as $list => [$name, $choices]) {
            MasterList::define($list, $name, $choices);
        }

        // Deleting or merging accounts: the reports a person wrote.
        AccountData::register();
        SocialNotifications::register();

        // Its actions in the activity log, in words (foundation ActivityLog).
        ActivityLog::actions('social-engagement', [
            'gallery_changed' => 'Changed the photo gallery settings',
            'connected' => 'Connected Instagram',
            'disconnected' => 'Disconnected Instagram',
            'post_shown' => 'Showed an Instagram post',
            'post_hidden' => 'Hid an Instagram post',
            'post_reported' => 'Reported an Instagram post',
        ]);

        // A published event has its hashtag at once; social-engagement:prune makes any that is missing.
        if (EventSubject::available()) {
            EventMenus::add('Feedback', 'photo-screen', fn (Event $event) => PublicGallery::isOn($event) && ($url = EventSubject::screenUrl($event))
                ? ['label' => 'Photo screen', 'url' => $url, 'icon' => 'images'] : null);
            Event::saved(function (Event $event) {
                try {
                    if ($event->status === Event::STATUS_PUBLISHED && SocialGallery::for((int) $event->organisation_id)?->active && EventSubject::activeUntil($event)->isFuture()) {
                        Hashtags::ensure($event);
                    } else {
                        Hashtags::follow($event);
                    }
                } catch (\Throwable $e) {
                    // Never in the way of saving an event.
                    static::logError('An event has no hashtag yet', ['event' => $event->uid, 'error' => $e->getMessage()]);
                }
            });
        }

        if ($this->app->runningInConsole()) {
            $this->commands([PrunePosts::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('social-engagement:prune')->dailyAt('04:10')->withoutOverlapping()->onOneServer();
        });
    }
}
