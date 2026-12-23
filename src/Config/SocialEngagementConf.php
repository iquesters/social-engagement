<?php

namespace Iquesters\SocialEngagement\Config;

use Iquesters\Foundation\Support\BaseConf;
use Iquesters\SocialEngagement\Enums\Module;

/** Settings of the Instagram galleries for the whole app (each organisation's own: social_galleries). */
class SocialEngagementConf extends BaseConf
{
    protected ?string $identifier = Module::SOCIAL_ENGAGEMENT;

    /** Off (default): no posts are read and no gallery is shown. */
    protected bool $enabled;

    /** The Meta app that people connect Instagram through (developers.facebook.com: App ID). */
    protected string $facebook_app_id;

    /** Its App secret. Stored encrypted. */
    protected string $facebook_app_secret;

    /** The Graph API version, e.g. v23.0. */
    protected string $graph_version;

    /** The platform's own Instagram name, without @: people tag it on their photo. */
    protected string $platform_handle;

    /** On: a post must also tag the platform's account. */
    protected bool $platform_tag_required;

    /** New posts are looked for every this many minutes. */
    protected int $read_minutes;

    /** How many pages of 50 posts are read from each account at a time. */
    protected int $read_pages;

    /** An event's hashtag works until this many days after the event. */
    protected int $hashtag_days_after_event;

    /** Posts are deleted this many days after they were posted on Instagram. 0: kept. */
    protected int $post_keep_days;

    protected function prepareDefault(BaseConf $default_values)
    {
        $default_values->enabled = false;
        $default_values->facebook_app_id = '';
        $default_values->facebook_app_secret = '';
        $default_values->graph_version = 'v23.0';
        $default_values->platform_handle = '';
        $default_values->platform_tag_required = true;
        $default_values->read_minutes = 60;
        $default_values->read_pages = 10;
        $default_values->hashtag_days_after_event = 30;
        $default_values->post_keep_days = 365;
    }

    protected function rules(): array
    {
        return [
            'enabled' => 'boolean',
            'facebook_app_id' => ['nullable', 'string', 'regex:/^\d{0,32}$/'],
            'facebook_app_secret' => 'nullable|string|max:255',
            'graph_version' => ['string', 'regex:/^v\d{1,3}\.\d$/'],
            'platform_handle' => ['nullable', 'string', 'regex:/^@?[A-Za-z0-9._]{1,30}$/'],
            'platform_tag_required' => 'boolean',
            'read_minutes' => 'integer|between:15,1440',
            'read_pages' => 'integer|between:1,100',
            'hashtag_days_after_event' => 'integer|between:0,3650',
            'post_keep_days' => 'integer|min:0|max:36500',
        ];
    }
}
