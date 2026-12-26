<?php

namespace Iquesters\SocialEngagement\Models;

/** The platform's own connected Instagram account: posts that name it are read, for every organisation. */
class SocialAccount extends SocialModel
{
    protected $table = 'social_accounts';

    protected $fillable = ['uid', 'external_id', 'username', 'page_id', 'access_token', 'status', 'last_error', 'last_read_at', 'created_by', 'updated_by'];

    /** Never in an answer or a log. */
    protected $hidden = ['access_token'];

    protected $casts = ['access_token' => 'encrypted', 'last_read_at' => 'datetime'];

    public const STATUS_LIST = 'social_account_status';

    public const CONNECTED = 'connected';

    /** Instagram no longer accepts it: someone has to connect again. */
    public const BROKEN = 'broken';

    public const STATUSES = [self::CONNECTED => 'Connected', self::BROKEN => 'Connect again'];

    public static function platform(): ?self
    {
        return self::query()->first();
    }
}
