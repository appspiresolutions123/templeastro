<?php

namespace App\Http\Controllers\Admin\Operations\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Shared list helpers for admin index screens: validated rows-per-page and
 * column sorting (`sort=column` ascending, `sort=-column` descending).
 */
trait PaginatesLists
{
    /**
     * Rows per page offered by the list footer.
     *
     * @var list<int>
     */
    protected static array $perPageOptions = [10, 25, 50, 100];

    /**
     * Rows per page from `per_page`, falling back to the default for anything not offered.
     */
    protected function perPage(Request $request, int $default = 25): int
    {
        $raw = $request->query('per_page');
        $value = is_string($raw) ? (int) $raw : $default;

        return in_array($value, self::$perPageOptions, true) ? $value : $default;
    }

    /**
     * Validated sort value: one of the allowed keys, optionally prefixed with "-".
     * Returns an empty string when the request asks for anything else.
     *
     * @param  list<string>  $allowed
     */
    protected function sortValue(Request $request, array $allowed): string
    {
        $raw = $request->query('sort');
        $sort = is_string($raw) ? $raw : '';

        return preg_match('/^-?[a-z_]+$/', $sort) === 1 && in_array(ltrim($sort, '-'), $allowed, true) ? $sort : '';
    }

    /**
     * Apply a validated sort to the query. `$columns` maps sort keys to a column
     * name or a closure receiving the builder and direction.
     *
     * @param  array<string, string|(Closure(Builder, string): void)>  $columns
     */
    protected function applySort(Builder $query, string $sort, array $columns): bool
    {
        $key = ltrim($sort, '-');

        if ($sort === '' || ! array_key_exists($key, $columns)) {
            return false;
        }

        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = $columns[$key];

        if ($column instanceof Closure) {
            $column($query, $direction);
        } else {
            $query->orderBy($column, $direction);
        }

        return true;
    }
}
