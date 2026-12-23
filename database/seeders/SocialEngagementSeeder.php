<?php

namespace Iquesters\SocialEngagement\Database\Seeders;

use Iquesters\Foundation\Database\Seeders\BaseSeeder;
use Iquesters\Foundation\Models\Module;
use Iquesters\Foundation\Support\MasterList;
use Iquesters\SocialEngagement\SocialEngagementServiceProvider;
use Iquesters\SocialEngagement\Support\SocialForms;
use Spatie\Permission\Models\Role;

class SocialEngagementSeeder extends BaseSeeder
{
    /** Sees the gallery's pages (limited to the organisations they administer). */
    public const MANAGE_PERMISSION = 'manage-social-engagement';

    /** Super-admins and organisation admins ("admin"). */
    public const MODULE_ROLES = ['super-admin', 'admin'];

    public const HASHTAG_TABLE = 'social-hashtag-table';

    public const POST_TABLE = 'social-post-table';

    protected string $moduleName = 'social-engagement';

    protected string $description = 'social-engagement module: Instagram posts with an event\'s hashtag, shown on its page';

    protected array $metas = [
        'module_icon' => 'fab fa-instagram',
        'module_sidebar_menu' => [
            [
                'key' => 'social-gallery',
                'icon' => 'fas fa-images',
                'label' => 'Instagram gallery',
                'route' => 'social-engagement.gallery',
                'permission' => self::MANAGE_PERMISSION,
            ],
            [
                'key' => 'social-hashtags',
                'icon' => 'fas fa-hashtag',
                'label' => 'Event hashtags',
                'permission' => self::MANAGE_PERMISSION,
                'table_schema' => [
                    'slug' => self::HASHTAG_TABLE,
                    'name' => 'Event hashtags',
                    'description' => 'The hashtag people use for each event',
                    'schema' => [
                        'entity' => 'social_hashtags',
                        'data_url' => '/social-engagement/hashtags/data',
                        'history' => true,
                        'record' => [
                            ['form' => SocialForms::HASHTAG, 'mode' => 'view', 'title' => 'Hashtag', 'when' => ['can_change' => '1']],
                        ],
                        'dt-options' => [
                            'columns' => [
                                ['data' => 'event', 'title' => 'Event', 'visible' => true],
                                ['data' => 'hashtag', 'title' => 'Hashtag', 'visible' => true],
                                ['data' => 'posts', 'title' => 'Posts shown', 'visible' => true],
                                ['data' => 'status_label', 'title' => 'Status', 'visible' => true],
                                ['data' => 'until', 'title' => 'Works until', 'visible' => true],
                            ],
                            'options' => ['pageLength' => 25, 'order' => [], 'responsive' => true],
                        ],
                        'default_view_mode' => 'table',
                    ],
                ],
            ],
            [
                'key' => 'social-posts',
                'icon' => 'fab fa-instagram',
                'label' => 'Instagram posts',
                'permission' => self::MANAGE_PERMISSION,
                'table_schema' => [
                    'slug' => self::POST_TABLE,
                    'name' => 'Instagram posts',
                    'description' => 'The posts found with your hashtags: show or hide them',
                    'schema' => [
                        'entity' => 'social_post_placements',
                        'data_url' => '/social-engagement/posts/data',
                        'history' => true,
                        'record' => [
                            ['html' => '/social-engagement/posts/{uid}/summary', 'title' => 'Post'],
                            ['form' => SocialForms::SHOW_POST, 'mode' => 'edit', 'title' => 'Show', 'when' => ['can_show' => '1']],
                            ['form' => SocialForms::HIDE_POST, 'mode' => 'edit', 'title' => 'Hide', 'when' => ['can_hide' => '1']],
                        ],
                        'dt-options' => [
                            'columns' => [
                                ['data' => 'username', 'title' => 'Instagram name', 'visible' => true],
                                ['data' => 'event', 'title' => 'Event', 'visible' => true],
                                ['data' => 'caption', 'title' => 'Text', 'visible' => true],
                                ['data' => 'status_label', 'title' => 'Status', 'visible' => true],
                                ['data' => 'when', 'title' => 'Posted', 'visible' => true],
                            ],
                            'options' => ['pageLength' => 25, 'order' => [], 'responsive' => true],
                        ],
                        'default_view_mode' => 'inbox',
                    ],
                ],
            ],
        ],
    ];

    /**
     * Its tables as entities (foundation's EntityDefinitions). Changed only by this module's own
     * code: the generic entity API may only read them (platform admins).
     */
    protected array $entities = [
        'social_accounts' => ['table_name' => 'social_accounts', 'fields' => [], 'personal' => ['access_token', 'username'], 'parent' => ['organisations', 'organisation_id'], 'api_writes' => false],
        'social_galleries' => ['table_name' => 'social_galleries', 'fields' => [], 'parent' => ['organisations', 'organisation_id'], 'api_writes' => false],
        'social_hashtags' => ['table_name' => 'social_hashtags', 'fields' => [], 'parent' => ['organisations', 'organisation_id'], 'api_writes' => false],
        'social_posts' => ['table_name' => 'social_posts', 'fields' => [], 'personal' => ['username', 'caption', 'media_url', 'permalink'], 'api_writes' => false],
        'social_post_placements' => ['table_name' => 'social_post_placements', 'fields' => [], 'parent' => ['organisations', 'organisation_id'], 'api_writes' => false],
        'social_post_reports' => ['table_name' => 'social_post_reports', 'fields' => [], 'person' => 'user_id', 'personal' => ['note'], 'parent' => ['social_post_placements', 'placement_id'], 'api_writes' => false],
    ];

    protected array $permissions = [
        self::MANAGE_PERMISSION,
    ];

    protected function seedCustom(): void
    {
        $roles = collect(self::MODULE_ROLES)->mapWithKeys(fn (string $name) => [$name => Role::findOrCreate($name, 'web')]);
        $roles['admin']->givePermissionTo(self::MANAGE_PERMISSION);
        Module::where('name', $this->moduleName)->first()?->assignRoles($roles->pluck('id')->all());

        // Only what is missing: a super-admin's own words stay.
        MasterList::seed(...array_keys(SocialEngagementServiceProvider::LISTS));
        SocialForms::syncAll();
    }
}
