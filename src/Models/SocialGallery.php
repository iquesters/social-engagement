<?php

namespace Iquesters\SocialEngagement\Models;

/** An organisation's gallery settings. */
class SocialGallery extends SocialModel
{
    protected $table = 'social_galleries';

    protected $fillable = ['uid', 'organisation_id', 'active', 'handle', 'approve_first', 'created_by', 'updated_by'];

    protected $casts = ['active' => 'boolean', 'approve_first' => 'boolean'];

    public static function for(int $organisationId): ?self
    {
        return self::query()->where('organisation_id', $organisationId)->first();
    }
}
