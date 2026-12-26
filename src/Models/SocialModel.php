<?php

namespace Iquesters\SocialEngagement\Models;

use Illuminate\Database\Eloquent\Model;
use Iquesters\Foundation\Support\Author;
use Iquesters\Foundation\Support\Uid;

/** A record of this module: a UUIDv7, and who made and changed it (foundation Author). */
abstract class SocialModel extends Model
{
    /** Whether the code said who changes it, such as the system: also when that is who it already was. */
    private bool $authorGiven = false;

    public function setUpdatedByAttribute(?int $author): void
    {
        $this->attributes['updated_by'] = $author;
        $this->authorGiven = true;
    }

    protected static function booted(): void
    {
        static::creating(function (self $row) {
            $row->uid ??= Uid::make();
            $row->created_by ??= Author::current();
        });
        static::saving(function (self $row) {
            if (! $row->authorGiven) {
                $row->updated_by = Author::current();
            }
        });
        static::saved(function (self $row) {
            $row->authorGiven = false;
        });
    }
}
