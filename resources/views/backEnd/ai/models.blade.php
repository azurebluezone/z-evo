@extends('backEnd.layouts.app')
@section('title', 'AI Model Lists')
@section('content')
@include('backEnd.ai.partials.loading')
<div data-ai-admin-page="provider-models">
    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="mb-0">Model lists</h5>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <div class="input-group input-group-sm" style="width: 260px;">
                    <span class="input-group-text"><i class="icon-base ri ri-search-line icon-16px" aria-hidden="true"></i></span>
                    <input type="search" class="form-control" placeholder="Search model or provider"
                        aria-label="Search model or provider" data-model-search autocomplete="off">
                </div>
                <x-admin.button variant="outline-secondary" size="sm" href="{{ route('admin.ai.provider.edit') }}" data-provider-back>Providers</x-admin.button>
            </div>
        </div>
    </div>

    @forelse($providers as $provider)
    <div class="card mb-4" data-model-provider="{{ $provider->id }}">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h5 class="mb-0" data-model-provider-name>{{ $provider->displayName() }}</h5>
                <span class="badge {{ $provider->last_test_ok === true ? 'bg-label-success' : ($provider->last_test_ok === false ? 'bg-label-danger' : 'bg-label-secondary') }}" data-model-provider-status>
                    {{ $provider->statusLabel() }}
                </span>
                <span class="badge bg-label-secondary" data-model-count="{{ $provider->id }}">{{ count($provider->modelIds()) }}</span>
            </div>
            <form method="POST" action="{{ route('admin.ai.provider.models.fetch') }}">
                @csrf
                <input type="hidden" name="provider_id" value="{{ $provider->id }}">
                <x-admin.button variant="outline-primary" size="sm" type="submit" data-model-fetch="{{ $provider->id }}">Refresh models</x-admin.button>
            </form>
        </div>
        <div class="card-body">
            @if($provider->modelIds() !== [])
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0" data-model-list="{{ $provider->id }}">
                    <thead>
                        <tr>
                            <th>Model</th>
                            <th>Status</th>
                            <th>Default</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($provider->modelIds() as $modelId)
                        <tr data-model-row="{{ $modelId }}">
                            <td><code data-model-id="{{ $modelId }}">{{ $modelId }}</code></td>
                            <td>
                                @if($provider->isModelEnabled($modelId))
                                <span class="badge bg-label-success" data-model-status="{{ $modelId }}">Enabled</span>
                                @else
                                <span class="badge bg-label-secondary" data-model-status="{{ $modelId }}">Disabled</span>
                                @endif
                            </td>
                            <td>
                                @if($provider->isDefaultModel($modelId))
                                <span class="badge bg-label-primary" data-model-default="{{ $modelId }}">Default</span>
                                @else
                                <span class="text-muted small">—</span>
                                @endif
                            </td>
                            <td class="text-end text-nowrap" style="width: 1%;">
                                {{-- One right-aligned row for every row action, the
                                     same shape the order page uses; the buttons
                                     never jump between columns now. --}}
                                <div class="d-inline-flex flex-nowrap align-items-center gap-1" data-model-actions>
                                    @unless($provider->isDefaultModel($modelId))
                                    <form method="POST" action="{{ route('admin.ai.provider.model.default', $provider) }}" class="d-inline">
                                        @csrf
                                        <input type="hidden" name="model" value="{{ $modelId }}">
                                        <x-admin.button variant="text-secondary" size="sm" shape="icon" ripple="true" type="submit"
                                            title="Set {{ $modelId }} as default" data-model-set-default="{{ $modelId }}">
                                            <i class="icon-base ri ri-star-line icon-22px" aria-hidden="true"></i>
                                        </x-admin.button>
                                    </form>
                                    @endunless
                                    <form method="POST" action="{{ route('admin.ai.provider.model.toggle', $provider) }}" class="d-inline">
                                        @csrf
                                        <input type="hidden" name="model" value="{{ $modelId }}">
                                        <x-admin.button variant="{{ $provider->isModelEnabled($modelId) ? 'text-secondary' : 'text-success' }}" size="sm" shape="icon" ripple="true" type="submit"
                                            title="{{ $provider->isModelEnabled($modelId) ? 'Disable' : 'Enable' }} {{ $modelId }}" data-model-toggle="{{ $modelId }}">
                                            <i class="icon-base ri ri-shut-down-line icon-22px" aria-hidden="true"></i>
                                        </x-admin.button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @else
            <div class="text-center py-3" data-model-empty="{{ $provider->id }}">
                <i class="icon-base ri ri-inbox-line ri-24px text-muted" aria-hidden="true"></i>
            </div>
            @endif
        </div>
    </div>
    @empty
    <div class="card"><div class="card-body text-center py-4">
        <i class="icon-base ri ri-inbox-line ri-24px text-muted" data-provider-empty aria-hidden="true"></i>
    </div></div>
    @endforelse

    <div class="card d-none" data-model-search-empty>
        <div class="card-body text-center py-4 text-muted">
            <i class="icon-base ri ri-search-line ri-24px d-block mb-2" aria-hidden="true"></i>
            No model or provider matches that search.
        </div>
    </div>
</div>
@endsection

@section('script')
<script>
(function () {
    // Model search. It filters the rows that are already on the page, so it
    // works without another request and keeps the provider cards honest: a
    // card disappears when none of its models match, and the count badges
    // still show how many models the provider really has.
    var input = document.querySelector('[data-model-search]');
    if (!input) return;

    var cards = [].slice.call(document.querySelectorAll('[data-model-provider]'));
    var empty = document.querySelector('[data-model-search-empty]');

    function matches(node, needle) {
        return (node.textContent || '').toLowerCase().indexOf(needle) !== -1;
    }

    function apply() {
        var needle = input.value.trim().toLowerCase();
        var visibleRows = 0;

        cards.forEach(function (card) {
            var name = card.querySelector('[data-model-provider-name]');
            var providerHits = needle !== '' && name && matches(name, needle);
            var rows = [].slice.call(card.querySelectorAll('[data-model-row]'));
            var shown = 0;

            rows.forEach(function (row) {
                var hit = needle === '' || providerHits || matches(row, needle);
                row.classList.toggle('d-none', !hit);
                if (hit) shown++;
            });

            card.classList.toggle('d-none', needle !== '' && shown === 0);
            visibleRows += shown;
        });

        if (empty) empty.classList.toggle('d-none', !(needle !== '' && visibleRows === 0));
    }

    input.addEventListener('input', apply);
    input.addEventListener('search', apply);
    apply();
})();
</script>
@endsection
