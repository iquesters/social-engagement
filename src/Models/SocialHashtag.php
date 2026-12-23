<?php

namespace Iquesters\SocialEngagement\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Iquesters\Organisation\Models\Organisation;

/** The hashtag of an event (subject_type, subject_uid): made by Hashtags, changed by its organisers. */
class SocialHashtag extends SocialModel
{
    protected $table = 'social_hashtags';

    protected $fillable = ['uid', 'organisation_id', 'subject_type', 'subject_uid', 'tag', 'tag_in_use', 'status', 'active_until', 'created_by', 'updated_by'];

    protected $casts = ['active_until' => 'datetime'];

    public const STATUS_LIST = 'social_hashtag_status';

    public const CURRENT = 'current';

    public const OLD = 'old';

    public const ENDED = 'ended';

    public const STATUSES = [self::CURRENT => 'In use', self::OLD => 'Replaced', self::ENDED => 'Ended'];

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'organisation_id');
    }

    /** @return HasMany<SocialPostPlacement, $this> */
    public function placements(): HasMany
    {
        return $this->hasMany(SocialPostPlacement::class, 'hashtag_id');
    }
}
