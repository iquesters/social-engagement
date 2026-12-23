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

    public static function platformTagRequired(): bool
    {
        return (bool) self::conf()->platform_tag_required;
    }

    /** Whether an organisation's posts can be read: through the platform's account, or its own. */
    public static function canRead(int $organisationId): bool
    {
        return SocialAccount::query()->where('status', SocialAccount::CONNECTED)
            ->where(fn ($q) => $q->whereNull('organisation_id')->orWhere('organisation_id', $organisationId))->exists();
    }
}
