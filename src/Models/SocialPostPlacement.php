<?php

namespace Iquesters\SocialEngagement\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Where a post shows: one hashtag's gallery. Hidden stays hidden, also when Instagram lists the post again.
 *
 * @property int $post_id
 * @property string $status
 */
class SocialPostPlacement extends SocialModel
{
    protected $table = 'social_post_placements';

    protected $fillable = ['uid', 'post_id', 'hashtag_id', 'organisation_id', 'status', 'checked_at', 'created_by', 'updated_by'];

    protected $casts = ['checked_at' => 'datetime'];

    public const STATUS_LIST = 'social_post_status';

    public const SHOWN = 'shown';

    /** Waits for an admin (approve first). */
    public const WAITING = 'waiting';

    /** Someone reported it: hidden until an admin has looked. */
    public const REPORTED = 'reported';

    public const HIDDEN = 'hidden';

    /** What an admin sees while Instagram doesn't find the post (its missing_since). Never saved: found again, it has the status it had. */
    public const DELETED = 'deleted';

    public const STATUSES = [self::SHOWN => 'Shown', self::WAITING => 'Waiting for you', self::REPORTED => 'Reported', self::HIDDEN => 'Hidden', self::DELETED => 'Deleted'];

    /**
     * This post's places in the same event's gallery, this one too: it has more than one when the
     * event got another hashtag (moved to a later day, its own taken meanwhile) and the post has both.
     *
     * @return Builder<SocialPostPlacement>
     */
    public function sameGallery(): Builder
    {
        return self::query()->where('post_id', $this->post_id)
            ->whereHas('hashtag', fn (Builder $q) => $q->where('subject_type', $this->hashtag->subject_type)->where('subject_uid', $this->hashtag->subject_uid));
    }

    /** The status an admin sees. */
    public function shownStatus(): string
    {
        return $this->post->missing_since ? self::DELETED : $this->status;
    }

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
