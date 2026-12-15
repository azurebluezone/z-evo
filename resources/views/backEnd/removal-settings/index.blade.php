@extends('backEnd.layouts.app')
@section('title', 'Removal Settings')

@section('content')
<div class="card rounded-0 mb-4">
    <div class="card-header header-elements" data-admin-header>
        <h5 class="mb-0">Removal Settings</h5>
        <div class="card-header-elements ms-auto">
            <x-admin.button variant="outline-secondary" shape="square" ripple="true" href="{{ route('admin.background-removal.index') }}">
                <i class="ri ri-image-circle-line me-1"></i> Background Removal
            </x-admin.button>
            <x-admin.button shape="square" ripple="true" href="{{ route('admin.removal-settings.create') }}" data-removal-add>
                <i class="ri ri-add-line me-1"></i> Add provider
            </x-admin.button>
        </div>
    </div>
</div>

@if($testResult)
    <div class="card rounded-0 mb-4" data-removal-test-result>
        <div class="card-body">
            <div class="alert {{ $testResult['ok'] ? 'alert-success' : 'alert-danger' }} mb-0">
                <strong>{{ $testResult['provider'] }}:</strong> {{ $testResult['message'] }}
            </div>
        </div>
    </div>
@endif

<div class="card rounded-0 mb-4">
    <div class="card-header border-bottom">
        <h5 class="card-title mb-0 fw-semibold">Background removal</h5>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('admin.background-removal.update') }}" class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            @csrf
            <x-admin.switch name="enabled" label="Background removal is active" :checked="$settings->enabled" />
            <x-admin.button type="submit" shape="square">Save</x-admin.button>
        </form>
    </div>
</div>

<div class="card rounded-0 mb-4">
    <div class="card-header border-bottom">
        <h5 class="card-title mb-0 fw-semibold">Providers</h5>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" data-removal-table>
            <thead>
                <tr>
                    <th>Provider</th>
                    <th>State</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($providers as $provider)
                    <tr data-removal-row="{{ $provider->id }}" data-sort-order="{{ $provider->sort_order }}">
                        <td><strong>{{ $provider->name }}</strong></td>
                        <td>
                            <span class="badge {{ $provider->enabled ? 'bg-label-success' : 'bg-label-secondary' }}">
                                {{ $provider->enabled ? 'Enabled' : 'Disabled' }}
                            </span>
                        </td>
                        <td class="text-end text-nowrap" style="width: 1%;">
                            <div class="d-inline-flex flex-nowrap align-items-center gap-1">
                                <x-admin.button variant="text-secondary" size="sm" shape="icon" ripple="true" type="button"
                                    title="Show base URL" aria-label="Show base URL for {{ $provider->name }}"
                                    data-bs-toggle="tooltip" data-bs-placement="top" data-bs-title="{{ $provider->base_url }}">
                                    <i class="icon-base ri ri-link icon-22px" aria-hidden="true"></i>
                                </x-admin.button>

                                <form method="POST" action="{{ route('admin.removal-settings.test', $provider) }}" class="d-inline">
                                    @csrf
                                    <x-admin.button variant="text-primary" size="sm" shape="icon" ripple="true" type="submit"
                                        title="Test this provider" data-removal-test="{{ $provider->id }}">
                                        <i class="icon-base ri ri-flask-line icon-22px" aria-hidden="true"></i>
                                    </x-admin.button>
                                </form>

                                <form method="POST" action="{{ route('admin.removal-settings.toggle', $provider) }}" class="d-inline">
                                    @csrf
                                    <x-admin.button variant="text-secondary" size="sm" shape="icon" ripple="true" type="submit"
                                        title="{{ $provider->enabled ? 'Disable' : 'Enable' }} this provider" data-removal-toggle="{{ $provider->id }}">
                                        <i class="icon-base ri ri-shut-down-line icon-22px" aria-hidden="true"></i>
                                    </x-admin.button>
                                </form>

                                <x-admin.button variant="text-secondary" size="sm" shape="icon" ripple="true"
                                    href="{{ route('admin.removal-settings.edit', $provider) }}" title="Edit provider" data-removal-edit="{{ $provider->id }}">
                                    <i class="icon-base ri ri-edit-line icon-22px" aria-hidden="true"></i>
                                </x-admin.button>

                                <form method="POST" action="{{ route('admin.removal-settings.destroy', $provider) }}" class="d-inline"
                                    onsubmit="return confirm('Delete this provider from the chain?');">
                                    @csrf
                                    <x-admin.button variant="text-danger" size="sm" shape="icon" ripple="true" type="submit"
                                        title="Delete provider" data-removal-delete="{{ $provider->id }}">
                                        <i class="icon-base ri ri-delete-bin-line icon-22px" aria-hidden="true"></i>
                                    </x-admin.button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="text-center text-muted py-4">
                            No provider rows yet.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card rounded-0 mb-4">
    <div class="card-header border-bottom">
        <h5 class="card-title mb-0 fw-semibold">Attempt log</h5>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0" data-removal-log>
            <thead>
                <tr>
                    <th>Time</th>
                    <th>Provider</th>
                    <th>Outcome</th>
                    <th>Quality</th>
                </tr>
            </thead>
            <tbody>
                @forelse($logs as $log)
                    <tr data-removal-log-row="{{ $log->id }}">
                        <td class="text-nowrap">{{ $log->attempted_at?->format('Y-m-d H:i:s') }}</td>
                        <td>
                            {{ $log->provider_name }}
                            @if($log->image)
                                <div class="small text-muted">{{ $log->image }}</div>
                            @endif
                        </td>
                        <td>
                            <span class="badge {{ $log->succeeded() ? 'bg-label-success' : 'bg-label-danger' }}">
                                {{ $log->outcomeLabel() }}
                            </span>
                        </td>
                        <td>{{ $log->quality_percent !== null ? number_format((float) $log->quality_percent, 1).'%' : '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="text-center text-muted py-4">No attempts recorded yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@endsection
