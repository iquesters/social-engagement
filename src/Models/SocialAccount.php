<?php

namespace Iquesters\SocialEngagement\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Iquesters\Organisation\Models\Organisation;

/** A connected Instagram account: an organisation's, or (no organisation) the platform's own. */
class SocialAccount extends SocialModel
{
    protected $table = 'social_accounts';

    protected $fillable = ['uid', 'organisation_id', 'external_id', 'username', 'page_id', 'access_token', 'status', 'last_error', 'last_read_at', 'created_by', 'updated_by'];

    /** Never in an answer or a log. */
    protected $hidden = ['access_token'];

    protected $casts = ['access_token' => 'encrypted', 'last_read_at' => 'datetime'];

    public const STATUS_LIST = 'social_account_status';

    public const CONNECTED = 'connected';

    /** Instagram no longer accepts it: someone has to connect again. */
    public const BROKEN = 'broken';

    public const STATUSES = [self::CONNECTED => 'Connected', self::BROKEN => 'Connect again'];

    public static function for(?int $organisationId): ?self
    {
        return self::query()->where('organisation_id', $organisationId)->first();
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'organisation_id');
    }
}
