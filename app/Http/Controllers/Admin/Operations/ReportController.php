<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Enums\Permission;
use App\Http\Controllers\Admin\Operations\Concerns\StreamsCsv;
use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Services\Reports\OperationsReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Operations reports (permission reports.view): request volume, funnel, time to offer and SLA,
 * revenue (also needs payments.view), busiest services and providers, and pilgrimage seats.
 */
class ReportController extends Controller
{
    use StreamsCsv;

    /**
     * Quick ranges offered above the reports (days back from today, IST).
     *
     * @var array<string, int>
     */
    private const PRESETS = ['4w' => 28, '12w' => 84, '26w' => 182, '52w' => 364];

    public function __construct(private OperationsReport $report) {}

    /**
     * Reports for the selected range (default: the last 12 weeks).
     */
    public function index(Request $request): Response
    {
        [$from, $to, $preset] = $this->range($request);
        $withRevenue = $request->user()->hasPermission(Permission::ViewPayments);

        return Inertia::render('admin/reports/Index', [
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'preset' => $preset],
            'presets' => collect(self::PRESETS)->map(fn (int $days, string $key) => ['value' => $key, 'label' => 'Last '.((int) round($days / 7)).' weeks'])->values(),
            'today' => CarbonImmutable::now(OperationsReport::TIMEZONE)->toDateString(),
            'report' => $this->report->build($from, $to, $withRevenue),
            'can' => ['revenue' => $withRevenue],
        ]);
    }

    /**
     * Audited CSV of every report section for the range, one metric per row.
     */
    public function export(Request $request): StreamedResponse
    {
        $purpose = $request->validate(['purpose' => ['required', 'string', 'min:5', 'max:255']])['purpose'];
        [$from, $to] = $this->range($request);
        $withRevenue = $request->user()->hasPermission(Permission::ViewPayments);
        $report = $this->report->build($from, $to, $withRevenue);

        AuditEvent::record('reports.exported', null, $purpose, [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'revenue' => $withRevenue,
        ], $request->user());

        return $this->streamCsv('operations-report-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv', ['section', 'item', 'metric', 'value'], function (callable $write) use ($report): void {
            $weeks = $report['weeks'];

            foreach ($report['summary'] as $metric => $value) {
                $write(['summary', 'all', $metric, $value]);
            }

            foreach ($report['bookingsByWeek'] as $series) {
                foreach ($series['counts'] as $i => $count) {
                    $write(['requests_per_week', $series['label'], 'week of '.$weeks[$i], $count]);
                }
            }

            foreach ($report['funnel'] as $step) {
                $write(['funnel', $step['label'], 'count', $step['count']]);
                $write(['funnel', $step['label'], 'percent_of_requests', $step['rate']]);
            }

            foreach (['offered', 'average_hours', 'median_hours', 'within_sla', 'late_offers', 'waiting_overdue', 'sla_rate'] as $metric) {
                $write(['time_to_offer', 'all', $metric, $report['timeToOffer'][$metric]]);
            }

            foreach ($report['timeToOffer']['by_domain'] as $row) {
                $write(['time_to_offer', $row['label'], 'average_hours', $row['average_hours']]);
                $write(['time_to_offer', $row['label'], 'sla_breaches', $row['breaches']]);
            }

            if ($report['revenue'] !== null) {
                foreach ($weeks as $i => $week) {
                    $write(['revenue_inr', 'week of '.$week, 'captured', $report['revenue']['captured'][$i] / 100]);
                    $write(['revenue_inr', 'week of '.$week, 'refunded', $report['revenue']['refunded'][$i] / 100]);
                }

                $write(['revenue_inr', 'all', 'net', $report['revenue']['net'] / 100]);
            }

            foreach ($report['topServices'] as $row) {
                $write(['top_services', $row['name'], 'requests', $row['requests']]);
                $write(['top_services', $row['name'], 'completed', $row['completed']]);
            }

            foreach ($report['topProviders'] as $row) {
                $write(['top_providers', $row['name'], 'requests', $row['requests']]);
                $write(['top_providers', $row['name'], 'completed', $row['completed']]);
            }

            foreach ($weeks as $i => $week) {
                $write(['pilgrimage_seats', 'week of '.$week, 'seats_committed', $report['pilgrimage']['seats'][$i]]);
            }

            foreach ($report['pilgrimage']['packages'] as $row) {
                $write(['pilgrimage_seats', $row['name'], 'seats_committed', $row['seats']]);
            }

            $write(['pilgrimage_seats', 'departures_in_range', 'sold_of_capacity', $report['pilgrimage']['sold'].' / '.$report['pilgrimage']['capacity']]);
        });
    }

    /**
     * Validated IST range from `preset` or `from`/`to` (at most a year).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string}
     */
    private function range(Request $request): array
    {
        $data = $request->validate([
            'preset' => ['nullable', 'in:'.implode(',', array_keys(self::PRESETS))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $today = CarbonImmutable::now(OperationsReport::TIMEZONE)->startOfDay();

        if (! empty($data['from']) && empty($data['preset'])) {
            $from = CarbonImmutable::parse($data['from'], OperationsReport::TIMEZONE);
            $to = ! empty($data['to']) ? CarbonImmutable::parse($data['to'], OperationsReport::TIMEZONE) : $today;

            if ($from->diffInDays($to) > OperationsReport::MAX_DAYS) {
                throw ValidationException::withMessages(['to' => 'Choose a range of at most one year.']);
            }

            return [$from, $to, ''];
        }

        $preset = $data['preset'] ?? '12w';

        return [$today->subDays(self::PRESETS[$preset] - 1), $today, $preset];
    }
}
