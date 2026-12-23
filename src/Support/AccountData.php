<?php

namespace Iquesters\SocialEngagement\Support;

use Iquesters\Foundation\Support\AccountLifecycle;
use Iquesters\SocialEngagement\Models\SocialPostReport;

/**
 * This module's part when someone deletes their account or merges two (foundation AccountLifecycle):
 * their reports stay for the organisers, without who wrote them and their words; or move.
 */
final class AccountData
{
    public static function register(): void
    {
        if (! class_exists(AccountLifecycle::class)) {
            return;
        }
        AccountLifecycle::eraser('social-engagement', function (int $userId) {
            SocialPostReport::query()->where('user_id', $userId)->update(['user_id' => null, 'note' => null]);
        });
        AccountLifecycle::mover('social-engagement', function (int $from, int $to) {
            SocialPostReport::query()->where('user_id', $from)->update(['user_id' => $to]);

            return [];
        });
    }
}
