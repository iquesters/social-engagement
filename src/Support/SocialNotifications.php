<?php

namespace Iquesters\SocialEngagement\Support;

use Illuminate\Support\Facades\Route;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\Models\OrganisationUserRole;
use Iquesters\SocialEngagement\Models\SocialPostPlacement;

/**
 * When iquesters/notifications is installed (without it nothing is sent; both also show on their
 * pages): an email to an organisation's admins when a post was reported, and an alert when the
 * platform's connection stopped.
 */
final class SocialNotifications
{
    private const TYPES = 'Iquesters\Notifications\Support\NotificationTypes';

    private const SENDER = 'Iquesters\Notifications\Notifications';

    private const ALERTS = 'Iquesters\Notifications\Support\Alerts';

    public static function register(): void
    {
        if (! class_exists(self::TYPES) || ! class_exists(self::SENDER)) {
            return;
        }
        app(self::TYPES)->register('social.post_reported', [
            'label' => 'Instagram post reported',
            'description' => 'Someone reported a post in your gallery: look at it and choose Show or Hide.',
            'module' => 'social-engagement',
            'variables' => ['name' => 'Name', 'organisation' => 'Organisation', 'link' => 'Page link'],
            'sample' => ['name' => 'Rahul Sen', 'organisation' => 'Riverside Alumni Association', 'link' => url('/social-engagement/gallery')],
            'defaults' => ['email' => [
                'subject' => 'Please check a reported Instagram post',
                'body' => "Dear {{name}},\n\nSomeone reported an Instagram post in the gallery of **{{organisation}}**. Please look at it and choose Show or Hide.\n\n[See your posts]({{link}})\n\n{{organisation}}",
            ]],
        ]);
    }

    public static function postReported(SocialPostPlacement $placement): void
    {
        self::toAdmins('social.post_reported', $placement->organisation_id, 'social-engagement.posts', $placement);
    }

    public static function connectionStopped(): void
    {
        if (class_exists(self::ALERTS)) {
            // Every gallery stops with it.
            (self::ALERTS)::raise('social-engagement.platform-connection', 'The platform\'s Instagram connection stopped', [
                'What to do' => 'Choose All organisations, open Photo gallery, and connect again.',
            ]);
        }
    }

    private static function toAdmins(string $type, int $organisationId, string $route, SocialPostPlacement $about): void
    {
        $organisation = Organisation::query()->find($organisationId);
        if (! $organisation || ! class_exists(self::SENDER)) {
            return;
        }
        $admins = OrganisationUserRole::query()->with('user')->where('organisation_id', $organisationId)->where('role', OrganisationUserRole::ROLE_ORG_ADMIN)->where('status', 'active')->get()->pluck('user')->filter();
        foreach ($admins as $admin) {
            (self::SENDER)::send($type, $organisationId, ['email' => $admin->email, 'name' => $admin->name, 'user_id' => $admin->id], [
                'name' => (string) $admin->name,
                'organisation' => (string) $organisation->name,
                'link' => Route::has($route) ? route($route) : '',
            ], $about);
        }
    }
}
