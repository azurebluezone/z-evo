@extends('backEnd.layouts.app')
@section('title', 'AI Test Console')
@section('content')
@include('backEnd.ai.partials.loading')
<div data-ai-admin-page="tests">
    {{-- Probe result from the provider test form, shown inline under the
         button instead of inside a popup. --}}
    @if($probe)
    <div class="card mb-4" data-test-probe>
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="mb-0">Latest provider test: {{ $probe['provider'] ?? 'Gateway' }}</h5>
            <span class="badge {{ ! empty($probe['ok']) ? 'bg-label-success' : 'bg-label-danger' }}">
                {{ ! empty($probe['ok']) ? ($probe['latency_ms'] ?? 0).' ms' : 'Failed' }}
            </span>
        </div>
        <div class="card-body">
            <div class="mb-2"><span class="badge bg-label-info me-2">Model</span><code>{{ $probe['model'] ?? 'auto' }}</code></div>
            @if(! empty($probe['error']))
            <div class="alert alert-danger mb-0" data-test-probe-error>{{ $probe['error'] }}</div>
            @else
            <div class="alert alert-success mb-0" data-test-probe-answer>{{ $probe['answer'] }}</div>
            @endif
        </div>
    </div>
    @endif

    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="mb-0">Test console</h5>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <x-admin.button variant="outline-secondary" size="sm" href="{{ route('admin.ai.features.index') }}">Features</x-admin.button>
                <x-admin.button variant="outline-secondary" size="sm" href="{{ route('admin.ai.provider.edit') }}">Providers</x-admin.button>
            </div>
        </div>
        <div class="card-body">
            <div class="row g-4 align-items-start">
                {{-- Left: the test button the admin already knows. --}}
                <div class="col-12 col-xl-5">
                    <form method="POST" action="{{ route('admin.ai.provider.test') }}" class="row g-2 align-items-end" data-provider-test-form>
                        @csrf
                        <div class="col-12">
                            <x-admin.select name="provider_id" label="Provider" id="test-provider"
                                :options="$providers->mapWithKeys(fn ($provider) => [$provider->id => $provider->displayName()])->all()"
                                :selected="$providers->firstWhere('is_default', true)?->id" />
                        </div>
                        <div class="col-12">
                            <x-admin.input name="model" label="Model (optional)" id="test-model" />
                        </div>
                        <div class="col-12">
                            <x-admin.button type="submit" class="w-100" data-test-run>Test provider</x-admin.button>
                        </div>
                    </form>
                </div>

                {{-- Right: the same four stat cards the admin header uses,
                     rendered here as a compact strip beside the Test button. --}}
                <div class="col-12 col-xl-7">
                    <div class="row g-3" data-test-stats>
                        @foreach($stats['cards'] as $card)
                        <div class="col-6">
                            <div class="card h-100">
                                <div class="card-body d-flex align-items-center gap-3">
                                    <div class="avatar">
                                        <span class="avatar-initial rounded-3 bg-label-{{ $card['tone'] }}">
                                            <i class="icon-base ri {{ $card['icon'] }} icon-24px" aria-hidden="true"></i>
                                        </span>
                                    </div>
                                    <div>
                                        <h5 class="mb-0">{{ $card['value'] === null ? '—' : number_format($card['value']) }}</h5>
                                        <small class="text-muted">{{ $card['label'] }}</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="mb-0">Recorded results</h5>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge bg-label-success">{{ $passed }} passed</span>
                <span class="badge bg-label-danger">{{ $failed }} failed</span>
            </div>
        </div>
        <div class="card-body border-bottom">
            <form method="GET" action="{{ route('admin.ai.tests.index') }}" class="row g-2 align-items-end" data-test-filter>
                <div class="col-12 col-md-6">
                    <x-admin.input name="q" label="Search" type="search" id="test-q" :value="$q" autocomplete="off" />
                </div>
                <div class="col-8 col-md-4">
                    <x-admin.select name="status" label="Status" id="test-status"
                        :options="['' => 'All results', 'passed' => 'Passed', 'failed' => 'Failed']"
                        :selected="$status" />
                </div>
                <div class="col-4 col-md-2 d-flex gap-2">
                    <x-admin.button type="submit" class="w-100">Filter</x-admin.button>
                    @if($q !== '' || $status !== '')
                    <x-admin.button variant="outline-secondary" href="{{ route('admin.ai.tests.index') }}" aria-label="Clear filters">Clear</x-admin.button>
                    @endif
                </div>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>Type</th>
                        <th>Target</th>
                        <th>Model</th>
                        <th>Status</th>
                        <th>Latency</th>
                        <th>Detail</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($results as $row)
                    <tr data-test-result="{{ $row['id'] }}" data-test-status="{{ $row['status'] }}">
                        <td class="text-nowrap">
                            <span class="d-block">{{ optional($row['at'])->format('d M Y') }}</span>
                            <small class="text-muted">{{ optional($row['at'])->format('H:i') }}</small>
                        </td>
                        <td><span class="badge bg-label-info">{{ $row['type'] }}</span></td>
                        <td><code>{{ $row['target'] !== '' ? $row['target'] : '—' }}</code></td>
                        <td>{{ $row['model'] ?? '—' }}</td>
                        <td>
                            <span class="badge {{ $row['ok'] ? 'bg-label-success' : 'bg-label-danger' }}">
                                {{ $row['ok'] ? 'Passed' : 'Failed' }}
                            </span>
                        </td>
                        <td class="text-nowrap">{{ $row['latency_ms'] !== null ? $row['latency_ms'].' ms' : '—' }}</td>
                        <td>
                            <details>
                                <summary>Open</summary>
                                @if(! empty($row['error']))
                                <div class="alert alert-danger small mt-2 mb-2">{{ $row['error'] }}</div>
                                @endif
                                @if(! empty($row['answer']))
                                <div class="alert alert-success small mt-2 mb-2">{{ $row['answer'] }}</div>
                                @endif
                                <pre class="small mb-0 mt-2">{{ json_encode($row['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                            </details>
                        </td>
                    </tr>
                    @empty
                    <tr data-test-empty>
                        <td colspan="7" class="text-center py-4">
                            <i class="icon-base ri ri-flask-line ri-24px text-muted d-block mb-2" aria-hidden="true"></i>
                            No recorded tests match this filter.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($results->hasPages())
        <div class="card-footer">
            {{ $results->links() }}
        </div>
        @endif
    </div>
</div>
@endsection
