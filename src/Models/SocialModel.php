<?php

namespace Iquesters\SocialEngagement\Models;

use Illuminate\Database\Eloquent\Model;
use Iquesters\Foundation\Support\Author;
use Iquesters\Foundation\Support\Uid;

/** A record of this module: a UUIDv7, and who made and changed it (foundation Author). */
abstract class SocialModel extends Model
{
    protected static function booted(): void
    {
        static::creating(function (self $row) {
            $row->uid ??= Uid::make();
            $row->created_by ??= Author::current();
        });
        static::saving(function (self $row) {
            if (! $row->isDirty('updated_by')) {
                $row->updated_by = Author::current();
            }
        });
    }
}
