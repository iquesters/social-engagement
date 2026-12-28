<?php

namespace Iquesters\SocialEngagement\Support;

use Illuminate\Support\Facades\Route;
use Iquesters\Foundation\Support\Messages;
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
    private const ALERTS = 'Iquesters\Notifications\Support\Alerts';

    public static function register(): void
    {
        Messages::declare('social.post_reported', [
            'on' => 'social-engagement.post.reported',
            'to' => fn (SocialPostPlacement $placement) => self::admins((int) $placement->organisation_id),
            'values' => fn (SocialPostPlacement $placement, array $data, array $person) => [
                'name' => (string) $person['name'],
                'organisation' => (string) Organisation::query()->find($placement->organisation_id)?->name,
                'link' => Route::has('social-engagement.posts') ? route('social-engagement.posts') : '',
            ],
            'label' => 'Instagram post reported',
            'description' => 'Someone reported a post in your gallery: look at it and choose Show or Hide.',
            'module' => 'social-engagement',
            'variables' => ['name' => 'Name', 'organisation' => 'Organisation', 'link' => 'Page link'],
            'sample' => ['name' => 'Rahul Sen', 'organisation' => 'Riverside Alumni Association', 'link' => url('/social-engagement/gallery')],
            'email' => [
                'subject' => 'Please check a reported Instagram post',
                'body' => "Dear {{name}},\n\nSomeone reported an Instagram post in the gallery of **{{organisation}}**. Please look at it and choose Show or Hide.\n\n[See your posts]({{link}})\n\n{{organisation}}",
            ],
            'recommended' => ['email'],
        ]);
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

    private static function admins(int $organisationId): array
    {
        if (! Organisation::query()->whereKey($organisationId)->exists()) {
            return [];
        }

        return OrganisationUserRole::query()->with('user')->where('organisation_id', $organisationId)->where('role', OrganisationUserRole::ROLE_ORG_ADMIN)->where('status', 'active')->get()->pluck('user')->filter()
            ->map(fn ($admin) => ['email' => $admin->email, 'name' => $admin->name, 'user_id' => $admin->id])->values()->all();
    }
}
