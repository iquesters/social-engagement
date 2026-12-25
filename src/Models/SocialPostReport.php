<?php

namespace Iquesters\SocialEngagement\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Iquesters\Foundation\Support\Author;

/**
 * "Report" on a post: who and why, and what an admin did.
 *
 * @property int|null $user_id
 */
class SocialPostReport extends SocialModel
{
    protected $table = 'social_post_reports';

    protected $fillable = ['uid', 'placement_id', 'user_id', 'reason', 'note', 'status', 'handled_at', 'created_by', 'updated_by'];

    protected $casts = ['handled_at' => 'datetime'];

    public const STATUS_LIST = 'social_report_status';

    public const OPEN = 'open';

    public const KEPT = 'kept';

    public const REMOVED = 'removed';

    public const STATUSES = [self::OPEN => 'To check', self::KEPT => 'Kept', self::REMOVED => 'Removed'];

    public const REASON_LIST = 'social_report_reason';

    public const REASONS = [
        'mine' => 'It is my post, and I want it removed',
        'in_photo' => 'I am in the photo or video',
        'offensive' => 'It is offensive or unlawful',
        'unrelated' => 'It has nothing to do with the event',
        'other' => 'Something else',
    ];

    /** @return BelongsTo<SocialPostPlacement, $this> */
    public function placement(): BelongsTo
    {
        return $this->belongsTo(SocialPostPlacement::class, 'placement_id');
    }

    /** @return BelongsTo<Model, $this> who reported; empty: the account was deleted */
    public function user(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'user_id');
    }

    public function by(): string
    {
        return $this->user_id === null ? 'Deleted user' : Author::name($this->user_id, $this->user?->name);
    }
}
