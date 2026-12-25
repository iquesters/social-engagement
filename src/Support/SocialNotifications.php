<?php

namespace Iquesters\SocialEngagement\Support;

use Illuminate\Support\Facades\Route;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\Models\OrganisationUserRole;
use Iquesters\SocialEngagement\Models\SocialAccount;
use Iquesters\SocialEngagement\Models\SocialPostPlacement;

/**
 * Emails to an organisation's admins, when iquesters/notifications is installed (without it
 * nothing is sent; both also show on their pages): a post was reported, the connection stopped.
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
        $variables = ['name' => 'Name', 'organisation' => 'Organisation', 'link' => 'Page link'];
        $sample = ['name' => 'Rahul Sen', 'organisation' => 'Riverside Alumni Association', 'link' => url('/social-engagement/gallery')];
        app(self::TYPES)->register('social.post_reported', [
            'label' => 'Instagram post reported',
            'description' => 'Someone reported a post in your gallery: it is hidden until you have looked at it.',
            'module' => 'social-engagement',
            'variables' => $variables,
            'sample' => $sample,
            'defaults' => ['email' => [
                'subject' => 'Please check a reported Instagram post',
                'body' => "Dear {{name}},\n\nSomeone reported an Instagram post in the gallery of **{{organisation}}**. It is hidden until you decide.\n\n[See your posts]({{link}})\n\n{{organisation}}",
            ]],
        ]);
        app(self::TYPES)->register('social.connection_stopped', [
            'label' => 'Instagram has to be connected again',
            'description' => 'Instagram no longer accepts the connection, e.g. after a password change.',
            'module' => 'social-engagement',
            'variables' => $variables,
            'sample' => $sample,
            'defaults' => ['email' => [
                'subject' => 'Please connect Instagram again',
                'body' => "Dear {{name}},\n\nInstagram no longer lets us read the posts that name **{{organisation}}**. This happens after a password change, for example. The posts in your gallery stay.\n\n[Connect again]({{link}})\n\n{{organisation}}",
            ]],
        ]);
    }

    public static function postReported(SocialPostPlacement $placement): void
    {
        self::toAdmins('social.post_reported', $placement->organisation_id, 'social-engagement.posts', $placement);
    }

    public static function connectionStopped(SocialAccount $account): void
    {
        if ($account->organisation_id !== null) {
            self::toAdmins('social.connection_stopped', $account->organisation_id, 'social-engagement.gallery', $account);
        } elseif (class_exists(self::ALERTS)) {
            // Every gallery without a connection of its own stops with it.
            (self::ALERTS)::raise('social-engagement.platform-connection', 'The platform\'s Instagram connection stopped', [
                'What to do' => 'Choose All organisations, open Instagram gallery, and connect again.',
            ]);
        }
    }

    private static function toAdmins(string $type, int $organisationId, string $route, SocialPostPlacement|SocialAccount $about): void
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
