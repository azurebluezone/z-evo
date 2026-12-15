@extends('backEnd.layouts.app')
@section('title', 'AI Logs')
@section('content')
@include('backEnd.ai.partials.loading')
<div data-ai-admin-page="logs">
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="mb-0">Redacted request logs</h5>
        </div>
        <div class="card-body">
            <form method="GET" action="{{ route('admin.ai.logs.index') }}" class="row g-2">
                <div class="col-12 col-md-3">
                    <select name="status" class="form-select">
                        <option value="">All statuses</option>
                        @foreach(['queued','streaming','done','failed','cancelled'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <input type="text" class="form-control" name="feature" value="{{ request('feature') }}" placeholder="Feature key">
                </div>
                <div class="col-12 col-md-3">
                    <input type="text" class="form-control" name="q" value="{{ request('q') }}" placeholder="Request UID">
                </div>
                <div class="col-12 col-md-3">
                    <x-admin.button type="submit">Filter</x-admin.button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr><th>When</th><th>Request</th><th>Feature</th><th>Status</th><th>Provider / model</th><th>Tokens</th><th>Cost</th><th>Latency</th><th>Payload</th></tr>
                </thead>
                <tbody>
                    @forelse($logs as $log)
                    <tr data-log-row="{{ $log['id'] }}">
                        <td class="text-nowrap">{{ $log['created_at']?->format('Y-m-d H:i:s') }}</td>
                        <td><code class="small">{{ $log['request_uid'] }}</code></td>
                        <td>{{ $log['feature_key'] }}</td>
                        <td>
                            <span class="badge {{ in_array($log['status'], ['failed','cancelled'], true) ? 'bg-label-danger' : 'bg-label-success' }}">
                                {{ $log['status'] }}
                            </span>
                        </td>
                        <td>{{ $log['provider'] ?? '-' }} / {{ $log['model'] ?? '-' }}</td>
                        <td>{{ $log['prompt_tokens'] }} + {{ $log['completion_tokens'] }}</td>
                        <td>{{ number_format((float) $log['cost_usd'], 6) }}</td>
                        <td>{{ $log['latency_ms'] !== null ? $log['latency_ms'].' ms' : '-' }}</td>
                        <td>
                            <details>
                                <summary>Redacted</summary>
                                <pre class="small mb-0 mt-2">{{ json_encode($log['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                @if($log['error_code'])
                                <div class="small text-danger mt-1">Error: {{ $log['error_code'] }}</div>
                                @endif
                            </details>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="9" class="text-center py-4"><i class="icon-base ri ri-inbox-line ri-24px text-muted" aria-hidden="true"></i></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-body">
            {{ $logs->links() }}
        </div>
    </div>
</div>
@endsection
