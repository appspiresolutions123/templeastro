<?php

namespace App\Http\Controllers\Partner\Concerns;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Validated list filters read from the query string. Values that fail their rule are dropped
 * (the list shows unfiltered) instead of redirecting, so a stale or edited link never breaks a page.
 */
trait ReadsListFilters
{
    /**
     * Validate list filters against their rules and keep only the values that pass.
     *
     * @param  array<string, list<mixed>|string>  $rules
     * @return array<string, string>
     */
    protected function listFilters(Request $request, array $rules): array
    {
        $filters = [];

        foreach ($rules as $key => $rule) {
            $value = $request->query($key);
            $value = is_string($value) ? trim($value) : null;

            if ($value === null || $value === '') {
                $filters[$key] = '';

                continue;
            }

            $filters[$key] = Validator::make([$key => $value], [$key => $rule])->passes() ? $value : '';
        }

        return $filters;
    }

    /**
     * Start of a Y-m-d date in the partner's timezone, in UTC.
     */
    protected function dayStart(string $date, string $timezone = 'Asia/Kolkata'): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $date, $timezone)->startOfDay()->utc();
    }

    /**
     * End of a Y-m-d date in the partner's timezone, in UTC.
     */
    protected function dayEnd(string $date, string $timezone = 'Asia/Kolkata'): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $date, $timezone)->endOfDay()->utc();
    }
}
