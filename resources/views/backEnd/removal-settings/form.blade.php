@extends('backEnd.layouts.app')
@section('title', $provider->exists ? 'Edit Removal Provider' : 'Add Removal Provider')

@section('content')
<div class="card rounded-0 mb-4">
    <div class="card-header header-elements" data-admin-header>
        <h5 class="mb-0">{{ $provider->exists ? 'Edit provider: '.$provider->name : 'Add provider' }}</h5>
        <div class="card-header-elements ms-auto">
            <x-admin.button variant="outline-secondary" shape="square" ripple="true" href="{{ route('admin.removal-settings.index') }}">
                <i class="ri ri-arrow-left-line me-1"></i> Back
            </x-admin.button>
            <x-admin.button shape="square" ripple="true" type="submit" form="removalProviderForm">
                <i class="ri ri-save-line me-1"></i> Save
            </x-admin.button>
        </div>
    </div>
</div>

<form method="POST"
    action="{{ $provider->exists ? route('admin.removal-settings.update', $provider) : route('admin.removal-settings.store') }}"
    id="removalProviderForm" data-removal-form>
    @csrf

    <div class="card rounded-0 mb-4">
        <div class="card-header border-bottom">
            <h5 class="card-title mb-0 fw-semibold">Provider</h5>
        </div>
        <div class="card-body">
            <div class="row g-4">
                <div class="col-12 col-md-6">
                    <x-admin.input name="name" label="Name" :value="$provider->name" required />
                </div>
                <div class="col-12 col-md-6">
                    <x-admin.input name="base_url" label="Base URL" type="url" :value="$provider->base_url" required />
                </div>
            </div>
        </div>
    </div>

    <div class="card rounded-0">
        <div class="card-header border-bottom">
            <h5 class="card-title mb-0 fw-semibold">API Key</h5>
        </div>
        <div class="card-body">
            <div class="row g-4 align-items-end">
                <div class="col-12 col-md-8">
                    <x-admin.input name="api_key" label="API Key" type="password" value="" autocomplete="new-password" />
                </div>
                <div class="col-12 col-md-4">
                    <span class="badge {{ $provider->exists && $provider->api_key ? 'bg-label-success' : 'bg-label-secondary' }}">
                        {{ $provider->exists && $provider->api_key ? 'Key stored' : 'No key' }}
                    </span>
                </div>
            </div>
        </div>
    </div>
</form>
@endsection
