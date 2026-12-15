@extends('backEnd.layouts.app')
@section('title', 'AI Features')
@section('content')
@include('backEnd.ai.partials.loading')
<div data-ai-admin-page="features">
    {{-- The master stop lives in the page action bar with the feature table,
         not in a separate card further down the page. --}}
    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="mb-0">AI features</h5>
            <div class="d-flex flex-wrap align-items-center gap-3" data-page-actions>
                <span class="badge {{ $killSwitch ? 'bg-label-danger' : 'bg-label-success' }}" data-kill-switch-state>
                    {{ $killSwitch ? 'Kill switch active' : 'AI routes reachable' }}
                </span>
                <form method="POST" action="{{ route('admin.ai.kill-switch') }}" class="d-flex flex-wrap align-items-center gap-2 mb-0" data-kill-switch-form data-ai-kill-switch>
                    @csrf
                    <span class="fw-semibold small">Global AI kill switch</span>
                    <x-admin.switch name="enabled" label="Stop every AI route" :checked="$killSwitch" id="kill-switch-enabled" />
                    <x-admin.button variant="danger" size="sm" ripple="true" type="submit" data-kill-switch-submit>Save</x-admin.button>
                </form>
                <x-admin.button variant="outline-primary" size="sm" ripple="true" href="{{ route('admin.ai.tests.index') }}" data-test-console>
                    <i class="icon-base ri ri-flask-line icon-16px me-1" aria-hidden="true"></i>Test console
                </x-admin.button>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Feature</th>
                        <th>State</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($features as $feature)
                    <tr data-feature="{{ $feature->key }}">
                        <td><code>{{ $feature->key }}</code></td>
                        <td>
                            <span class="badge {{ $feature->enabled ? 'bg-label-success' : 'bg-label-secondary' }}" data-feature-state="{{ $feature->key }}">
                                {{ $feature->enabled ? 'ON' : 'OFF' }}
                            </span>
                        </td>
                        <td class="text-end text-nowrap" style="width: 1%;">
                            {{-- Switch, Save and Test share one right-aligned row;
                                 the old layout split them across two columns, so
                                 the Save and Test buttons never lined up. --}}
                            <div class="d-inline-flex flex-nowrap align-items-center gap-2" data-feature-actions>
                                <form method="POST" action="{{ route('admin.ai.features.update', $feature) }}" class="d-inline-flex align-items-center gap-2" data-feature-toggle="{{ $feature->key }}">
                                    @csrf
                                    <x-admin.switch name="enabled" :checked="$feature->enabled" :id="'feature-'.$feature->key" :label-hidden="true" />
                                    <x-admin.button variant="primary" size="sm" ripple="true" type="submit" data-feature-save="{{ $feature->key }}">Save</x-admin.button>
                                </form>
                                <form method="POST" action="{{ route('admin.ai.features.test', $feature) }}" class="d-inline" data-feature-test="{{ $feature->key }}">
                                    @csrf
                                    <x-admin.button variant="outline-primary" size="sm" ripple="true" type="submit" data-feature-test-button="{{ $feature->key }}">Test</x-admin.button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="3" class="text-center py-4"><i class="icon-base ri ri-inbox-line ri-24px text-muted" aria-hidden="true"></i></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">Recent control-panel audit</h5>
        </div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead>
                    <tr><th>When</th><th>Action</th><th>Target</th><th>Actor</th></tr>
                </thead>
                <tbody>
                    @forelse($audit as $row)
                    <tr>
                        <td>{{ $row->created_at?->format('Y-m-d H:i:s') }}</td>
                        <td><code>{{ $row->action }}</code></td>
                        <td>{{ $row->target_type }} {{ $row->target_id }}</td>
                        <td>{{ $row->actor_id ?? 'system' }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="text-muted">No audit rows yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
