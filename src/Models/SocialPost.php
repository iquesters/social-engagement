<?php

namespace Iquesters\SocialEngagement\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** A public Instagram post that carries one of our hashtags. Posts that match nothing are never saved. */
class SocialPost extends SocialModel
{
    protected $table = 'social_posts';

    protected $fillable = ['uid', 'external_id', 'permalink', 'media_type', 'media_url', 'username', 'caption', 'like_count', 'comments_count', 'posted_at', 'last_seen_at', 'missing_since', 'checked_at', 'created_by', 'updated_by'];

    protected $casts = ['posted_at' => 'datetime', 'last_seen_at' => 'datetime', 'missing_since' => 'datetime', 'checked_at' => 'datetime', 'like_count' => 'integer', 'comments_count' => 'integer'];

    /** @return HasMany<SocialPostPlacement, $this> */
    public function placements(): HasMany
    {
        return $this->hasMany(SocialPostPlacement::class, 'post_id');
    }
}
