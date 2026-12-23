<?php

namespace Iquesters\SocialEngagement\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Where a post shows: one hashtag's gallery. Hidden stays hidden, also when Instagram lists the post again. */
class SocialPostPlacement extends SocialModel
{
    protected $table = 'social_post_placements';

    protected $fillable = ['uid', 'post_id', 'hashtag_id', 'organisation_id', 'status', 'created_by', 'updated_by'];

    public const STATUS_LIST = 'social_post_status';

    public const SHOWN = 'shown';

    /** Waits for an admin (approve first). */
    public const WAITING = 'waiting';

    /** Someone reported it: hidden until an admin has looked. */
    public const REPORTED = 'reported';

    public const HIDDEN = 'hidden';

    public const STATUSES = [self::SHOWN => 'Shown', self::WAITING => 'Waiting for you', self::REPORTED => 'Reported', self::HIDDEN => 'Hidden'];

    /** @return BelongsTo<SocialPost, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class, 'post_id');
    }

    /** @return BelongsTo<SocialHashtag, $this> */
    public function hashtag(): BelongsTo
    {
        return $this->belongsTo(SocialHashtag::class, 'hashtag_id');
    }

    /** @return HasMany<SocialPostReport, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(SocialPostReport::class, 'placement_id');
    }
}
