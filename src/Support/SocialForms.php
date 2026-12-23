<?php

namespace Iquesters\SocialEngagement\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Iquesters\Foundation\Support\Author;
use Iquesters\Foundation\Support\Uid;

/** The module's form schemas (rebuilt by social-engagement:seed). */
final class SocialForms
{
    /** An organisation's gallery: on, its Instagram name, approve first ({uid} = the organisation). */
    public const GALLERY = 'social-gallery-settings';

    /** Continue to Facebook ({uid} = the organisation). */
    public const CONNECT = 'social-connect';

    /** The same for the platform's account. */
    public const CONNECT_PLATFORM = 'social-connect-platform';

    /** Disconnect Instagram ({uid} = the organisation). */
    public const DISCONNECT = 'social-disconnect';

    /** Disconnect the platform's account. */
    public const DISCONNECT_PLATFORM = 'social-disconnect-platform';

    /** An event's hashtag ({uid} = the hashtag). */
    public const HASHTAG = 'social-hashtag';

    /** Show or hide a post ({uid} = its place in a gallery). */
    public const SHOW_POST = 'social-post-show';

    public const HIDE_POST = 'social-post-hide';

    public static function syncAll(): void
    {
        self::upsert(self::GALLERY, 'Instagram gallery settings', self::gallery());
        self::upsert(self::CONNECT, 'Connect Instagram', self::button('/social-engagement/gallery/{uid}/connect', 'Continue to Facebook', 'Opening'));
        self::upsert(self::CONNECT_PLATFORM, 'Connect the platform\'s Instagram', self::button('/social-engagement/platform/connect', 'Continue to Facebook', 'Opening'));
        self::upsert(self::DISCONNECT, 'Disconnect Instagram', self::button('/social-engagement/gallery/{uid}/disconnect', 'Disconnect', 'Disconnecting'));
        self::upsert(self::DISCONNECT_PLATFORM, 'Disconnect the platform\'s Instagram', self::button('/social-engagement/platform/disconnect', 'Disconnect', 'Disconnecting'));
        self::upsert(self::HASHTAG, 'Event hashtag', self::hashtag());
        self::upsert(self::SHOW_POST, 'Show a post', self::button('/social-engagement/posts/{uid}/show', 'Show this post', 'Saving'));
        self::upsert(self::HIDE_POST, 'Hide a post', self::button('/social-engagement/posts/{uid}/hide', 'Hide this post', 'Saving'));
    }

    public static function gallery(): array
    {
        return [
            'endpoint' => '/social-engagement/gallery/{uid}',
            'method' => 'PUT',
            'submitButtonLabel' => 'Save',
            'allowEdit' => true,
            'modes' => ['edit' => ['allowCancel' => true, 'allowDelete' => false], 'view' => ['allowDelete' => false]],
            'fields' => [
                ['id' => 'active', 'label' => 'Show Instagram posts on our event pages', 'type' => 'checkbox', 'size' => 12],
                ['id' => 'handle', 'label' => 'Your Instagram name', 'type' => 'text', 'maxLength' => 200, 'placeholder' => 'e.g. @riversidealumni', 'helperText' => 'People write this name in their post, so we know it is about you.'],
                ['id' => 'new_posts', 'label' => 'New posts', 'type' => 'radio', 'required' => true, 'default' => 'show', 'inline' => false, 'options' => [
                    ['value' => 'show', 'label' => 'Show them straight away'],
                    ['value' => 'approve', 'label' => 'Wait until we approve them'],
                ]],
            ],
        ];
    }

    public static function hashtag(): array
    {
        return [
            'endpoint' => '/social-engagement/hashtags/{uid}',
            'method' => 'PUT',
            'submitButtonLabel' => 'Save hashtag',
            'allowEdit' => true,
            'modes' => ['edit' => ['allowCancel' => true, 'allowDelete' => false], 'view' => ['allowDelete' => false]],
            'fields' => [
                ['id' => 'tag', 'label' => 'Hashtag', 'type' => 'text', 'required' => true, 'maxLength' => Hashtags::MAX + 1, 'helperText' => 'Letters and numbers, without spaces. Posts with the old hashtag still count.'],
            ],
        ];
    }

    private static function button(string $endpoint, string $label, string $busy): array
    {
        return [
            'endpoint' => $endpoint,
            'method' => 'POST',
            'submitButtonLabel' => $label,
            'submittingLabel' => $busy,
            'allowCancel' => false,
            'modes' => ['edit' => ['allowCancel' => false, 'allowDelete' => false]],
            'fields' => [],
        ];
    }

    private static function upsert(string $slug, string $name, array $schema): void
    {
        if (! Schema::hasTable('form_schemas')) {
            return;
        }
        $existing = DB::table('form_schemas')->where('slug', $slug)->first(['uid', 'created_at']);
        DB::table('form_schemas')->updateOrInsert(['slug' => $slug], [
            ...Author::system(),
            'uid' => $existing->uid ?? Uid::make(),
            'name' => $name,
            'description' => "Social engagement module form ({$slug}); social-engagement:seed rebuilds it",
            'schema' => json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'status' => 'active',
            'created_at' => $existing->created_at ?? now(),
            'updated_at' => now(),
        ]);
    }
}
