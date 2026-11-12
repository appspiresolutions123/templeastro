<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Festival;
use App\Services\Calendar\CalendarExporter;
use Illuminate\Http\Response;

/**
 * "Add to calendar" for one published festival occurrence: an all-day event labelled with its
 * region and convention.
 */
class FestivalCalendarController extends Controller
{
    /**
     * Download the occurrence as an .ics file.
     */
    public function __invoke(string $locale, string $year, string $slug, string $occurrence, CalendarExporter $exporter): Response
    {
        $festival = Festival::query()->where('status', 'published')->where('slug', $slug)->firstOrFail();

        $record = $festival->occurrences()->published()
            ->where('year', (int) $year)
            ->whereKey((int) $occurrence)
            ->firstOrFail();

        return $exporter->response($exporter->festivalOccurrence($record, $locale), $festival->slug.'-'.$year.'-'.$record->id.'.ics');
    }
}
