@extends('backEnd.layouts.app')
@section('title', $provider ? 'Edit AI Provider' : 'Add AI Provider')
@section('content')
@include('backEnd.ai.partials.loading')
@php($modelIds = $provider ? $provider->modelIds() : [])
<div data-ai-admin-page="provider-form">
    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="mb-0">{{ $provider ? 'Edit provider' : 'Add provider' }}</h5>
            <div class="d-flex flex-wrap align-items-center gap-2">
                @if($provider)
                <form method="POST" action="{{ route('admin.ai.provider.models.fetch') }}">
                    @csrf
                    <input type="hidden" name="provider_id" value="{{ $provider->id }}">
                    <x-admin.button variant="outline-primary" size="sm" type="submit" data-provider-fetch>Refresh models</x-admin.button>
                </form>
                @endif
                <x-admin.button variant="outline-secondary" href="{{ route('admin.ai.provider.edit') }}">Back to providers</x-admin.button>
            </div>
        </div>
        <div class="card-body">
            <form method="POST"
                action="{{ $provider ? route('admin.ai.provider.row.update', $provider) : route('admin.ai.provider.update') }}"
                class="row g-3" data-provider-form>
                @csrf

                <div class="col-12 col-md-4">
                    <label class="form-label" for="provider-name">Name</label>
                    <input type="text" class="form-control" id="provider-name" name="name"
                        value="{{ old('name', $provider->name ?? '') }}" placeholder="Our API (5050)">
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label" for="provider-kind">Kind</label>
                    <select class="form-select" id="provider-kind" name="provider">
                        <option value="openai_compatible" @selected(old('provider', $provider->provider ?? 'openai_compatible') === 'openai_compatible')>OpenAI-compatible</option>
                        <option value="env" @selected(old('provider', $provider->provider ?? '') === 'env')>Environment sync (.env)</option>
                    </select>
                    <div class="form-text"></div>
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label" for="provider-model">Default model</label>
                    @if($modelIds !== [])
                    <select class="form-select" id="provider-model" name="model" data-provider-model-select>
                        @if($provider && $provider->model && ! in_array($provider->model, $modelIds, true))
                        <option value="{{ $provider->model }}" @selected(old('model', $provider->model) === $provider->model)>{{ $provider->model }}</option>
                        @endif
                        @foreach($modelIds as $modelId)
                        <option value="{{ $modelId }}" @selected(old('model', $provider->model ?? '') === $modelId)>{{ $modelId }}</option>
                        @endforeach
                    </select>
                    @else
                    <input type="text" class="form-control" id="provider-model" name="model"
                        value="{{ old('model', $provider->model ?? '') }}" placeholder="mission" data-provider-model-input>
                    @endif
                </div>

                <div class="col-12 col-md-8">
                    <label class="form-label" for="provider-base-url">Base URL</label>
                    <input type="url" class="form-control" id="provider-base-url" name="base_url"
                        value="{{ old('base_url', $provider->base_url ?? '') }}" placeholder="http://127.0.0.1:5050/v1">
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label" for="provider-key">API key</label>
                    <input type="password" class="form-control" id="provider-key" name="api_key" value="" autocomplete="new-password">
                    <span class="badge {{ $provider && $provider->api_key ? 'bg-label-success' : 'bg-label-secondary' }} mt-2" data-provider-masked>
                        {{ $provider && $provider->api_key ? 'Key stored' : 'No key' }}
                    </span>
                </div>

                <div class="col-6 col-md-2">
                    <label class="form-label" for="provider-temperature">Temperature</label>
                    <input type="number" step="0.01" min="0" max="2" class="form-control" id="provider-temperature" name="temperature"
                        value="{{ old('temperature', $provider->temperature ?? 0.7) }}">
                </div>

                <div class="col-6 col-md-2">
                    <label class="form-label" for="provider-max-tokens">Max tokens</label>
                    <input type="number" min="1" max="8192" class="form-control" id="provider-max-tokens" name="max_tokens"
                        value="{{ old('max_tokens', $provider->max_tokens ?? 1024) }}">
                </div>

                <div class="col-12 col-md-4 d-flex align-items-end gap-3">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" value="1" id="provider-default" name="is_default"
                            @checked($provider?->is_default)>
                        <label class="form-check-label" for="provider-default">Make default</label>
                    </div>
                    <x-admin.button type="submit">Save provider</x-admin.button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
