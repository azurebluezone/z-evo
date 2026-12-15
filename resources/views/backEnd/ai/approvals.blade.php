@extends('backEnd.layouts.app')
@section('title', 'AI Approvals')
@section('content')
@include('backEnd.ai.partials.loading')
<div data-ai-admin-page="approvals">
    <div class="card mb-4">
        <div class="card-header"><h5 class="mb-0">Propose a coupon</h5></div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.ai.approvals.propose') }}" class="row g-3" data-propose-coupon>
                @csrf
                <div class="col-12 col-md-2">
                    <label class="form-label" for="proposal-code">Code</label>
                    <input type="text" class="form-control" id="proposal-code" name="code" value="{{ old('code') }}" required>
                </div>
                <div class="col-12 col-md-2">
                    <label class="form-label" for="proposal-type">Type</label>
                    <select class="form-select" id="proposal-type" name="type">
                        <option value="percent" @selected(old('type', 'percent') === 'percent')>Percent</option>
                        <option value="fixed" @selected(old('type') === 'fixed')>Fixed BDT</option>
                    </select>
                </div>
                <div class="col-12 col-md-2">
                    <label class="form-label" for="proposal-value">Value</label>
                    <input type="number" step="0.01" min="0.01" class="form-control" id="proposal-value" name="value" value="{{ old('value') }}" required>
                </div>
                <div class="col-12 col-md-2">
                    <label class="form-label" for="proposal-min">Min spend</label>
                    <input type="number" step="0.01" min="0" class="form-control" id="proposal-min" name="min_amount" value="{{ old('min_amount', 0) }}">
                </div>
                <div class="col-12 col-md-2">
                    <label class="form-label" for="proposal-uses">Uses</label>
                    <input type="number" min="0" class="form-control" id="proposal-uses" name="usage_limit" value="{{ old('usage_limit', 0) }}">
                </div>
                <div class="col-12 col-md-2 d-flex align-items-end">
                    <x-admin.button type="submit" class="w-100">Propose</x-admin.button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h5 class="mb-0">Approval queue</h5></div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr><th>ID</th><th>What will happen</th><th>Status</th><th>Request</th><th>Control</th></tr>
                </thead>
                <tbody>
                    @forelse($actions as $action)
                    @php($summary = $summaries[$action->id] ?? ['title' => $action->action_type, 'lines' => []])
                    <tr data-action-row="{{ $action->id }}">
                        <td>#{{ $action->id }}</td>
                        <td>
                            <strong data-action-summary>{{ $summary['title'] }}</strong>
                            @foreach($summary['lines'] as $line)
                            <div class="small">{{ $line }}</div>
                            @endforeach
                            <details class="mt-1">
                                <summary>Payload</summary>
                                <pre class="small mb-0 mt-2">{{ json_encode($action->payload_json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                                @if($action->result_json)
                                <pre class="small mb-0 mt-2 text-success">{{ json_encode($action->result_json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                                @endif
                                @if($action->reject_reason)
                                <div class="small text-danger mt-1">Reason: {{ $action->reject_reason }}</div>
                                @endif
                            </details>
                        </td>
                        <td>
                            <span class="badge {{ in_array($action->status, ['executed'], true) ? 'bg-label-success' : (in_array($action->status, ['rejected','failed'], true) ? 'bg-label-danger' : 'bg-label-warning') }}">
                                {{ ucfirst($action->status) }}
                            </span>
                        </td>
                        <td>
                            @if($action->request_id)
                            <a href="{{ route('admin.ai.logs.index', ['q' => '']) }}">#{{ $action->request_id }}</a>
                            @else
                            -
                            @endif
                        </td>
                        <td>
                            @if(in_array($action->status, ['pending', 'approved'], true))
                            <div class="d-flex flex-wrap gap-2">
                                <form method="POST" action="{{ route('admin.ai.approvals.approve', $action) }}" data-approve-action="{{ $action->id }}">
                                    @csrf
                                    <x-admin.button size="sm" type="submit">Approve {{ $summary['title'] }}</x-admin.button>
                                </form>
                                <form method="POST" action="{{ route('admin.ai.approvals.reject', $action) }}" class="d-flex gap-1" data-reject-action="{{ $action->id }}">
                                    @csrf
                                    <input type="text" class="form-control form-control-sm" name="reason" placeholder="Reject reason" required minlength="5" style="min-width: 160px">
                                    <x-admin.button variant="outline-danger" size="sm" type="submit">Reject</x-admin.button>
                                </form>
                            </div>
                            @else
                            <span class="small">Closed</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="text-center py-4"><i class="icon-base ri ri-inbox-line ri-24px text-muted" aria-hidden="true"></i></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
