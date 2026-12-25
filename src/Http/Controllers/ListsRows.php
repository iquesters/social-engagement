<?php

namespace Iquesters\SocialEngagement\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Iquesters\Foundation\System\Http\ApiResponse;

/** The rows of a generic table: a page of them, sorted by its columns. */
trait ListsRows
{
    /**
     * @param  array<string, string|Builder<*>>  $sorts  the table's column => what it sorts by
     * @param  callable(Collection): iterable<array>  $row
     */
    protected function rows(Request $request, Builder $query, array $sorts, callable $row): JsonResponse
    {
        $offset = max(0, (int) self::text($request, 'offset'));
        $length = min(100, max(1, (int) (self::text($request, 'length') ?: 25)));
        $total = (clone $query)->count();
        // ?sort=status_label,-when sorts by several (Shift-click).
        foreach (array_filter(explode(',', self::text($request, 'sort'))) as $sort) {
            if ($column = $sorts[ltrim($sort, '-')] ?? null) {
                $query->orderBy($column, str_starts_with($sort, '-') ? 'desc' : 'asc');
            }
        }

        return ApiResponse::success(collect($row($query->latest('id')->skip($offset)->take($length)->get()))->values()->all(), 'OK', 200, ['pagination' => ['total' => $total, 'offset' => $offset, 'length' => $length]]);
    }

    /** A value of the address; a list (?search[]=x) is not one. */
    protected static function text(Request $request, string $key): string
    {
        return is_string($value = $request->query($key)) ? trim($value) : '';
    }

    /** Words other people wrote, for a list: the generic table puts a value on the page as HTML, so nothing here may be a tag. */
    private static function plain(?string $text): string
    {
        return str_replace(['<', '>'], ['‹', '›'], (string) $text);
    }
}
