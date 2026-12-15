<?php

namespace App\Http\Controllers\Admin\Ai;

use App\Http\Controllers\Controller;
use App\Models\AiAuditLog;
use App\Models\AiFeature;
use App\Models\AiPersona;
use App\Models\AiProviderSetting;
use App\Services\Admin\PageStats;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/**
 * The AI test console.
 *
 * Every provider, feature and persona test already writes an ai_audit_logs
 * row. This screen turns those rows into one searchable list: the admin sees
 * what was tested, against which target, whether it passed, how long it took
 * and the answer or error, without a popup.
 */
class AiTestController extends Controller
{
    private const ACTIONS = ['provider.tested', 'persona.tested', 'feature.tested'];

    public function __construct()
    {
        $this->middleware('permission:ai-feature-list', ['only' => ['index']]);
    }

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        $logs = AiAuditLog::query()
            ->whereIn('action', self::ACTIONS)
            ->latest('id')
            ->limit(500)
            ->get();

        $personaKeys = AiPersona::query()
            ->whereIn('id', $logs->where('action', 'persona.tested')->pluck('target_id')->filter()->all())
            ->pluck('key', 'id');

        $featureKeys = AiFeature::query()
            ->whereIn('id', $logs->where('action', 'feature.tested')->pluck('target_id')->filter()->all())
            ->pluck('key', 'id');

        $rows = $logs
            ->map(fn (AiAuditLog $log) => $this->row($log, $personaKeys->all(), $featureKeys->all()))
            ->values();

        $passed = $rows->where('ok', true)->count();
        $failed = $rows->count() - $passed;

        $filtered = $rows->filter(function (array $row) use ($q, $status): bool {
            if ($status === 'passed' && ! $row['ok']) {
                return false;
            }

            if ($status === 'failed' && $row['ok']) {
                return false;
            }

            if ($q === '') {
                return true;
            }

            $haystack = strtolower(implode(' ', array_filter([
                $row['action'],
                $row['type'],
                $row['target'],
                $row['model'],
                $row['answer'],
                $row['error'],
            ], static fn ($value) => $value !== null)));

            return str_contains($haystack, strtolower($q));
        })->values();

        $page = max(1, (int) $request->query('page', 1));
        $perPage = 20;

        $results = new LengthAwarePaginator(
            $filtered->forPage($page, $perPage)->values(),
            $filtered->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('backEnd.ai.tests', [
            'results' => $results,
            'q' => $q,
            'status' => $status,
            'passed' => $passed,
            'failed' => $failed,
            'providers' => AiProviderSetting::query()->orderBy('name')->get(),
            'probe' => $request->session()->get('provider_test'),
            // The same four header cards, rendered beside the test button.
            'stats' => app(PageStats::class)->cards($request),
        ]);
    }

    /**
     * @param  array<int,string>  $personaKeys
     * @param  array<int,string>  $featureKeys
     * @return array<string,mixed>
     */
    private function row(AiAuditLog $log, array $personaKeys, array $featureKeys): array
    {
        $data = is_array($log->after_json) ? $log->after_json : [];
        $ok = (bool) ($data['ok'] ?? false);

        $type = 'Test';
        $target = (string) ($log->target_id ?? '');

        if ($log->action === 'provider.tested') {
            $type = 'Provider';
            $target = (string) ($data['provider'] ?? $target);
        } elseif ($log->action === 'persona.tested') {
            $type = 'Persona';
            $target = (string) ($personaKeys[(int) $log->target_id] ?? ('#'.$log->target_id));
        } elseif ($log->action === 'feature.tested') {
            $type = 'Feature';
            $target = (string) ($featureKeys[(int) $log->target_id] ?? ('#'.$log->target_id));
        }

        return [
            'id' => $log->id,
            'action' => $log->action,
            'type' => $type,
            'target' => $target,
            'model' => $data['model'] ?? null,
            'ok' => $ok,
            'status' => $ok ? 'passed' : 'failed',
            'latency_ms' => $data['latency_ms'] ?? null,
            'answer' => $data['answer'] ?? null,
            'error' => $data['error'] ?? null,
            'at' => $log->created_at,
            'payload' => $data,
        ];
    }
}
