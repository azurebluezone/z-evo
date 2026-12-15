<?php

namespace App\Services\Ai;

use App\Models\AiFeature;
use App\Models\AiRequest;
use Illuminate\Support\Carbon;

class AiUsageService
{
    public function summary(int $days = 14): array
    {
        $start = Carbon::today()->subDays(max(1, $days) - 1);

        $rows = AiRequest::query()
            ->where('created_at', '>=', $start)
            ->get(['feature_key', 'provider', 'status', 'cost_usd', 'prompt_tokens', 'completion_tokens', 'latency_ms', 'created_at']);

        $daily = [];
        $feature = [];
        $providers = [];
        $latencies = [];
        $totals = ['requests' => 0, 'errors' => 0, 'cost' => 0.0, 'prompt' => 0, 'completion' => 0];

        foreach ($rows as $row) {
            $date = $row->created_at?->toDateString() ?? $start->toDateString();
            $cost = (float) $row->cost_usd;
            $error = in_array($row->status, ['failed', 'cancelled'], true);

            $daily[$date] ??= ['date' => $date, 'requests' => 0, 'errors' => 0, 'cost' => 0.0];
            $daily[$date]['requests']++;
            $daily[$date]['errors'] += $error ? 1 : 0;
            $daily[$date]['cost'] += $cost;

            $key = (string) ($row->feature_key ?: 'unknown');
            $feature[$key] ??= ['feature' => $key, 'requests' => 0, 'errors' => 0, 'cost' => 0.0];
            $feature[$key]['requests']++;
            $feature[$key]['errors'] += $error ? 1 : 0;
            $feature[$key]['cost'] += $cost;

            // One row per provider, so the admin can see which provider the
            // requests actually went to even with many custom rows.
            $providerKey = (string) ($row->provider ?: 'unknown');
            $providers[$providerKey] ??= ['provider' => $providerKey, 'requests' => 0, 'errors' => 0, 'prompt' => 0, 'completion' => 0, 'cost' => 0.0];
            $providers[$providerKey]['requests']++;
            $providers[$providerKey]['errors'] += $error ? 1 : 0;
            $providers[$providerKey]['prompt'] += (int) $row->prompt_tokens;
            $providers[$providerKey]['completion'] += (int) $row->completion_tokens;
            $providers[$providerKey]['cost'] += $cost;

            $totals['requests']++;
            $totals['errors'] += $error ? 1 : 0;
            $totals['cost'] += $cost;
            $totals['prompt'] += (int) $row->prompt_tokens;
            $totals['completion'] += (int) $row->completion_tokens;

            if ($row->latency_ms !== null) {
                $latencies[] = (int) $row->latency_ms;
            }
        }

        ksort($daily);

        $totals['error_rate'] = $totals['requests'] > 0 ? $totals['errors'] / $totals['requests'] : 0.0;
        $totals['p95'] = $this->p95($latencies);
        $totals['cost'] = round($totals['cost'], 6);

        $features = array_values($feature);
        usort($features, fn ($a, $b) => $b['cost'] <=> $a['cost']);

        $rate = $this->bdtRate();

        $totals['bdt_rate'] = $rate;
        $totals['cost_bdt'] = round($totals['cost'] * $rate, 2);

        $providerRows = array_values($providers);
        usort($providerRows, function (array $a, array $b): int {
            return ($b['requests'] <=> $a['requests']) ?: ($b['cost'] <=> $a['cost']);
        });

        foreach ($providerRows as &$providerRow) {
            $providerRow['cost'] = round($providerRow['cost'], 6);
            $providerRow['cost_bdt'] = round($providerRow['cost'] * $rate, 2);
        }
        unset($providerRow);

        return [
            'daily' => array_values($daily),
            'features' => $features,
            'providers' => $providerRows,
            'totals' => $totals,
            'caps' => $this->caps(),
        ];
    }

    public function caps(): array
    {
        $global = (float) config('ai.daily_budget_usd', 0);
        $spentToday = (float) AiRequest::query()->whereDate('created_at', today())->sum('cost_usd');
        $features = [];
        $rate = $this->bdtRate();

        foreach (AiFeature::query()->orderBy('key')->get(['key', 'daily_budget_usd']) as $feature) {
            $budget = (float) $feature->daily_budget_usd;

            if ($budget <= 0) {
                continue;
            }

            $spent = (float) AiRequest::query()
                ->where('feature_key', $feature->key)
                ->whereDate('created_at', today())
                ->sum('cost_usd');

            $features[] = [
                'key' => $feature->key,
                'budget' => $budget,
                'spent' => round($spent, 6),
                'budget_bdt' => round($budget * $rate, 2),
                'spent_bdt' => round($spent * $rate, 2),
                'exhausted' => $spent >= $budget,
                'alert' => $spent >= ($budget * 0.8),
            ];
        }

        return [
            'global_budget' => $global,
            'global_spent' => round($spentToday, 6),
            'global_budget_bdt' => round($global * $rate, 2),
            'global_spent_bdt' => round($spentToday * $rate, 2),
            'bdt_rate' => $rate,
            'global_exhausted' => $global > 0 && $spentToday >= $global,
            'global_alert' => $global > 0 && $spentToday >= ($global * 0.8),
            'features' => $features,
        ];
    }

    private function bdtRate(): float
    {
        return (float) config('ai.bdt_per_usd', 120);
    }

    private function p95(array $values): int
    {
        if ($values === []) {
            return 0;
        }

        sort($values);
        $index = (int) ceil(count($values) * 0.95) - 1;
        $index = max(0, min(count($values) - 1, $index));

        return (int) $values[$index];
    }
}
