<?php

namespace Iquesters\SocialEngagement\Config;

use Iquesters\Foundation\Support\BaseConf;
use Iquesters\SocialEngagement\Enums\Module;

/** Settings of the Instagram galleries for the whole app (each organisation's own: social_galleries). */
class SocialEngagementConf extends BaseConf
{
    protected ?string $identifier = Module::SOCIAL_ENGAGEMENT;

    /** Off (default): Meta's messages are ignored and no gallery is shown. */
    protected bool $enabled;

    /** The Meta app the platform's Instagram is connected through (developers.facebook.com: App ID). */
    protected string $facebook_app_id;

    /** Its App secret. Stored encrypted. */
    protected string $facebook_app_secret;

    /** The Graph API version, e.g. v23.0. */
    protected string $graph_version;

    /** The platform's own Instagram name, without @: people write it in their post. */
    protected string $platform_handle;

    /** An event's hashtag works until this many days after the event. */
    protected int $hashtag_days_after_event;

    /** Posts are deleted this many days after they were posted on Instagram. 0: kept. */
    protected int $post_keep_days;

    /** Hours after which a post on a page someone opens is read again, on the day it was posted. */
    protected int $check_first_day_hours;

    /** Days after which it is read again later. Instagram's address of a picture works for about 4 days. */
    protected int $check_later_days;

    /** Hours after which a post Instagram no longer finds is asked about once more. Still not found: its text and picture address are emptied. */
    protected int $check_missing_hours;

    /** How many times an organisation's admins can press "Fetch now" in 24 hours. */
    protected int $fetch_times_per_day;

    /** Minutes between two of those. */
    protected int $fetch_gap_minutes;

    protected function prepareDefault(BaseConf $default_values)
    {
        $default_values->enabled = false;
        $default_values->facebook_app_id = '';
        $default_values->facebook_app_secret = '';
        $default_values->graph_version = 'v23.0';
        $default_values->platform_handle = '';
        $default_values->hashtag_days_after_event = 30;
        $default_values->post_keep_days = 365;
        $default_values->check_first_day_hours = 6;
        $default_values->check_later_days = 3;
        $default_values->check_missing_hours = 24;
        $default_values->fetch_times_per_day = 4;
        $default_values->fetch_gap_minutes = 30;
    }

    protected function rules(): array
    {
        return [
            'enabled' => 'boolean',
            'facebook_app_id' => ['nullable', 'string', 'regex:/^\d{0,32}$/'],
            'facebook_app_secret' => 'nullable|string|max:255',
            'graph_version' => ['string', 'regex:/^v\d{1,3}\.\d$/'],
            'platform_handle' => ['nullable', 'string', 'regex:/^@?[A-Za-z0-9._]{1,30}$/'],
            'hashtag_days_after_event' => 'integer|between:0,3650',
            'post_keep_days' => 'integer|min:0|max:36500',
            'check_first_day_hours' => 'integer|between:1,24',
            'check_later_days' => 'integer|between:1,365',
            'check_missing_hours' => 'integer|between:1,720',
            'fetch_times_per_day' => 'integer|between:1,100',
            'fetch_gap_minutes' => 'integer|between:1,1440',
        ];
    }
}
