@extends('backEnd.layouts.app')
@section('title', 'Confirm AI Action')
@section('content')
@include('backEnd.ai.partials.loading')
<div data-ai-admin-page="approval-confirm" class="card">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h5 class="mb-0">Confirm action #{{ $action->id }}</h5>
        <span class="badge bg-label-warning" data-approval-expiry>Expires {{ $expiresAt?->format('Y-m-d H:i:s') }}</span>
    </div>
    <div class="card-body">
        <h6 class="mb-2" data-approval-summary>{{ $summary['title'] }}</h6>
        @if($summary['lines'] !== [])
        <ul class="mb-3">
            @foreach($summary['lines'] as $line)
            <li>{{ $line }}</li>
            @endforeach
        </ul>
        @endif

        <dl class="row">
            <dt class="col-sm-3">Action type</dt>
            <dd class="col-sm-9"><code>{{ $action->action_type }}</code></dd>
            <dt class="col-sm-3">Payload</dt>
            <dd class="col-sm-9"><pre class="small mb-0">{{ json_encode($action->payload_json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></dd>
        </dl>

        <form method="POST" action="{{ route('admin.ai.approvals.execute', $action) }}" data-execute-action="{{ $action->id }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div class="mb-3">
                <label class="form-label" for="approval-token">Signed approval token</label>
                <textarea class="form-control font-monospace small" id="approval-token" rows="3" readonly>{{ $token }}</textarea>
            </div>
            <x-admin.button variant="success" type="submit" data-execute-submit>Execute once</x-admin.button>
            <x-admin.button variant="outline-secondary" href="{{ route('admin.ai.approvals.index') }}">Cancel</x-admin.button>
        </form>
    </div>
</div>
@endsection
