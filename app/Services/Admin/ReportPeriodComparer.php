<?php

namespace App\Services\Admin;

use Illuminate\Support\Carbon;

/**
 * Percentage change between a report range and the window immediately before
 * it.
 *
 * Several report pages (overview, expenses, marketing, analytics) render a
 * "vs previous period" badge next to a KPI. Each controller owns its own
 * metric query, so this class only owns the window arithmetic and the delta;
 * the caller passes a callback that recomputes the same metrics for the
 * previous window. That keeps a card and its badge on one formula.
 *
 * A KPI whose previous value was zero has no percentage. It is null, not
 * infinity, and the view prints "no previous period".
 */
class ReportPeriodComparer
{
    /**
     * @param  array{0: Carbon|string, 1: Carbon|string}|null  $range
     * @param  array<string, mixed>  $current
     * @param  callable(Carbon, Carbon): array<string, mixed>  $previous
     * @return array{from: string, to: string, label: string, totals: array<string, mixed>, delta: array<string, float|null>}|null
     */
    public function build(?array $range, array $current, callable $previous): ?array
    {
        if ($range === null || count($range) !== 2) {
            return null;
        }

        $from = Carbon::parse($range[0]);
        $to = Carbon::parse($range[1]);

        $dayCount = (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1;

        $previousTo = $from->copy()->startOfDay()->subDay()->endOfDay();
        $previousFrom = $previousTo->copy()->startOfDay()->subDays($dayCount - 1)->startOfDay();

        $totals = $previous($previousFrom, $previousTo);

        if (! is_array($totals)) {
            return null;
        }

        $delta = [];
        foreach ($current as $key => $now) {
            // Marketing totals carry a nested channel table; only scalars have
            // a meaningful percentage change.
            if (! is_numeric($now)) {
                continue;
            }

            $before = isset($totals[$key]) && is_numeric($totals[$key])
                ? (float) $totals[$key]
                : 0.0;

            $delta[$key] = $before != 0.0
                ? round(((float) $now - $before) / $before * 100, 1)
                : null;
        }

        return [
            'from' => $previousFrom->toDateTimeString(),
            'to' => $previousTo->toDateTimeString(),
            'label' => $previousFrom->isSameDay($previousTo)
                ? $previousFrom->format('d M Y')
                : $previousFrom->format('d M Y').' - '.$previousTo->format('d M Y'),
            'totals' => $totals,
            'delta' => $delta,
        ];
    }
}
