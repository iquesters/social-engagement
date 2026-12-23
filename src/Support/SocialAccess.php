<?php

namespace Iquesters\SocialEngagement\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Iquesters\Organisation\Support\OrganisationAccess;
use Iquesters\Organisation\Support\OrganisationContext;

/** Who manages galleries: each organisation's admins theirs; super-admins every one, and the platform's connection. */
final class SocialAccess
{
    /** @return int[] */
    public static function organisationIds(?Authenticatable $user): array
    {
        return array_map('intval', OrganisationAccess::adminOrganisationIds($user));
    }

    public static function isPlatformAdmin(?Authenticatable $user): bool
    {
        return OrganisationAccess::isPlatformAdmin($user);
    }

    public static function canManage(?Authenticatable $user, ?int $organisationId): bool
    {
        return $organisationId === null ? self::isPlatformAdmin($user) : in_array($organisationId, self::organisationIds($user), true);
    }

    /** @return int[] what the lists show: the header's organisation, or every one they manage */
    public static function shownOrganisationIds(?Authenticatable $user): array
    {
        return app(OrganisationContext::class)->listed($user, self::organisationIds($user));
    }
}
