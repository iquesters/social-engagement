<?php

namespace Iquesters\SocialEngagement\Support;

use Iquesters\Foundation\Support\ConfProvider;
use Iquesters\SocialEngagement\Config\SocialEngagementConf;
use Iquesters\SocialEngagement\Enums\Module;
use Iquesters\SocialEngagement\Models\SocialAccount;

/** The module's settings, and what they mean together. */
final class Settings
{
    public static function conf(): SocialEngagementConf
    {
        /** @var SocialEngagementConf */
        return ConfProvider::from(Module::SOCIAL_ENGAGEMENT);
    }

    public static function on(): bool
    {
        return (bool) self::conf()->enabled;
    }

    /** The platform's Instagram name without @, or empty. */
    public static function platformHandle(): string
    {
        return Caption::handle((string) self::conf()->platform_handle) ?? '';
    }

    /** Whether posts can be read: the platform's account is connected. */
    public static function canRead(): bool
    {
        return SocialAccount::query()->where('status', SocialAccount::CONNECTED)->exists();
    }
}
