@extends('backEnd.layouts.app')
@section('title', 'AI Provider')
@section('content')
@include('backEnd.ai.partials.loading')
<div data-ai-admin-page="provider">
    <style>
        /* The admin theme overrides the browser's default details hiding, so
           the address is hidden explicitly until the info icon is clicked. */
        .provider-base-url > summary { list-style: none; }
        .provider-base-url > summary::-webkit-details-marker { display: none; }
        .provider-base-url:not([open]) > code { display: none; }
        .provider-base-url[open] > code { display: block; }
    </style>
    @if(session('provider_test'))
    @php($probe = session('provider_test'))
    <div class="card mb-4" data-provider-test-result>
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="mb-0">{{ $probe['provider'] }} / {{ $probe['model'] }}</h5>
            <span class="badge {{ $probe['ok'] ? 'bg-label-success' : 'bg-label-danger' }}">
                {{ $probe['ok'] ? $probe['latency_ms'].' ms' : 'Failed' }}
            </span>
        </div>
        <div class="card-body">
            @if($probe['ok'])
            <div class="alert alert-success mb-0" data-provider-test-answer>{{ $probe['answer'] }}</div>
            @else
            <div class="alert alert-danger mb-0" data-provider-test-error>{{ $probe['error'] }}</div>
            @endif
        </div>
    </div>
    @endif

    {{--
        The live test card. It is filled by fetch() so the real model answer
        appears in place; the old inline model <select> and the submit spinner
        are intentionally gone.
    --}}
    <div class="card mb-4 d-none" data-provider-test-panel>
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="mb-0">Model test</h5>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge bg-label-secondary" data-provider-model-label>—</span>
                <span class="badge bg-label-secondary" data-provider-test-latency>—</span>
                <span class="badge bg-label-secondary" data-provider-test-state>Idle</span>
            </div>
        </div>
        <div class="card-body">
            <div class="alert alert-danger d-none" data-provider-test-error></div>

            <div class="mb-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                    <span class="fw-semibold">Reasoning</span>
                    <span class="text-muted small" data-provider-test-reasoning-note></span>
                </div>
                <pre class="bg-light p-3 rounded mb-0" data-provider-test-reasoning style="white-space: pre-wrap; word-break: break-word; max-height: 18rem; overflow: auto;"></pre>
            </div>

            <div class="mb-3">
                <span class="fw-semibold d-block mb-1">Stream</span>
                <pre class="bg-light p-3 rounded mb-0" data-provider-test-stream style="white-space: pre-wrap; word-break: break-word; max-height: 14rem; overflow: auto;"></pre>
            </div>

            <div class="mb-3">
                <span class="fw-semibold d-block mb-1">Response</span>
                <div class="alert alert-success mb-0" data-provider-test-response></div>
            </div>

            <details>
                <summary class="text-muted small">Raw JSON</summary>
                <pre class="bg-light p-3 rounded mt-2" data-provider-test-raw style="white-space: pre-wrap; word-break: break-word; max-height: 20rem; overflow: auto;"></pre>
            </details>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="mb-0">OpenAI-compatible providers</h5>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <x-admin.button variant="outline-primary" href="{{ route('admin.ai.provider.models') }}" data-provider-models-link>Model lists</x-admin.button>
                <x-admin.button variant="outline-secondary" href="{{ route('admin.ai.tests.index') }}" data-provider-tests-link>Test console</x-admin.button>
                <form method="POST" action="{{ route('admin.ai.provider.sync-env') }}">
                    @csrf
                    <x-admin.button variant="outline-secondary" type="submit" data-provider-sync-env>Sync from .env</x-admin.button>
                </form>
                <x-admin.button href="{{ route('admin.ai.provider.create') }}" data-provider-add>Add provider</x-admin.button>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Provider</th>
                        <th>Base URL</th>
                        <th>Model</th>
                        <th>Status</th>
                        <th>State</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($providers as $provider)
                    @php($models = $provider->modelIds())
                    <tr data-provider-row="{{ $provider->id }}">
                        <td>
                            <strong>{{ $provider->displayName() }}</strong>
                            @if($provider->is_default)
                            <span class="badge bg-label-primary ms-1" data-provider-default>Default</span>
                            @endif
                        </td>
                        <td>
                            {{-- The long URL is not worth a column-width cell. The
                                 row keeps a small info icon; the address is one
                                 click away and also in the native tooltip. --}}
                            <details class="provider-base-url d-inline-block" data-provider-base-url="{{ $provider->base_url }}">
                                <summary class="btn btn-sm btn-icon btn-text-secondary rounded-pill waves-effect"
                                    title="{{ $provider->base_url }}" aria-label="Show base URL">
                                    <i class="icon-base ri ri-information-line icon-22px" aria-hidden="true"></i>
                                </summary>
                                <code class="mt-1 small text-muted" style="max-width: 260px; overflow-wrap: anywhere;">{{ $provider->base_url }}</code>
                            </details>
                        </td>
                        <td>
                            @if($models !== [])
                            <form method="POST" action="{{ route('admin.ai.provider.model.default', $provider) }}"
                                class="d-inline provider-model-form" data-provider-model-form="{{ $provider->id }}">
                                @csrf
                                <select name="model" class="row-status-select" aria-label="Change default model for {{ $provider->displayName() }}"
                                    data-provider-model-select="{{ $provider->id }}"
                                    style="background-color:rgba(105,108,255,.16);color:#696cff;border:1px solid #696cff44;border-radius:30px;padding:3px 10px 3px 10px;font-size:0.775rem;font-weight:600;cursor:pointer;appearance:none;-webkit-appearance:none;outline:none;min-width:120px;max-width:180px;text-align:center;">
                                    @if($provider->model && ! in_array($provider->model, $models, true))
                                    <option class="text-dark bg-white" value="{{ $provider->model }}" selected>{{ $provider->model }}</option>
                                    @endif
                                    @foreach($models as $modelId)
                                    <option class="text-dark bg-white" value="{{ $modelId }}" @selected($provider->model === $modelId)>{{ $modelId }}</option>
                                    @endforeach
                                </select>
                                <span class="small text-muted ms-1 d-none" data-provider-model-status>...</span>
                            </form>
                            @else
                            <code>{{ $provider->model }}</code>
                            <a href="{{ route('admin.ai.provider.models') }}" class="small ms-1">Fetch models</a>
                            @endif
                        </td>
                        <td>
                            <span class="badge {{ $provider->last_test_ok === true ? 'bg-label-success' : ($provider->last_test_ok === false ? 'bg-label-danger' : 'bg-label-secondary') }}"
                                data-provider-status="{{ $provider->id }}">{{ $provider->statusLabel() }}</span>
                        </td>
                        <td>
                            <span class="badge {{ $provider->is_active ? 'bg-label-success' : 'bg-label-secondary' }}" data-provider-active="{{ $provider->id }}">
                                {{ $provider->is_active ? 'Enabled' : 'Disabled' }}
                            </span>
                        </td>
                        <td class="text-end text-nowrap" style="width: 1%;">
                            {{-- One horizontal action row. The old flex-wrap made
                                 each button drop to a new line, so the column
                                 looked like a vertical stack. --}}
                            <div class="d-inline-flex flex-nowrap align-items-center gap-1" data-provider-actions>
                                <form method="POST" action="{{ route('admin.ai.provider.test') }}" class="d-inline provider-test-form"
                                    data-spinner="off" data-provider-test-form="{{ $provider->id }}">
                                    @csrf
                                    <input type="hidden" name="provider_id" value="{{ $provider->id }}">
                                    <x-admin.button variant="text-primary" size="sm" shape="icon" ripple="true" type="submit"
                                        title="Test this provider" data-provider-test="{{ $provider->id }}">
                                        <i class="icon-base ri ri-flask-line icon-22px" aria-hidden="true"></i>
                                    </x-admin.button>
                                </form>

                                <form method="POST" action="{{ route('admin.ai.provider.row.toggle', $provider) }}" class="d-inline">
                                    @csrf
                                    <x-admin.button variant="text-secondary" size="sm" shape="icon" ripple="true" type="submit"
                                        title="{{ $provider->is_active ? 'Disable' : 'Enable' }} this provider" data-provider-toggle="{{ $provider->id }}">
                                        <i class="icon-base ri ri-shut-down-line icon-22px" aria-hidden="true"></i>
                                    </x-admin.button>
                                </form>

                                @unless($provider->is_default)
                                <form method="POST" action="{{ route('admin.ai.provider.row.default', $provider) }}" class="d-inline">
                                    @csrf
                                    <x-admin.button variant="text-secondary" size="sm" shape="icon" ripple="true" type="submit"
                                        title="Make default" data-provider-make-default="{{ $provider->id }}">
                                        <i class="icon-base ri ri-star-line icon-22px" aria-hidden="true"></i>
                                    </x-admin.button>
                                </form>
                                @endunless

                                <x-admin.button variant="text-secondary" size="sm" shape="icon" ripple="true"
                                    href="{{ route('admin.ai.provider.row.edit', $provider) }}" title="Edit provider" data-provider-edit="{{ $provider->id }}">
                                    <i class="icon-base ri ri-edit-line icon-22px" aria-hidden="true"></i>
                                </x-admin.button>

                                <form method="POST" action="{{ route('admin.ai.provider.row.destroy', $provider) }}" class="d-inline"
                                    onsubmit="return confirm('Delete this provider? Its API key is removed too.');">
                                    @csrf
                                    <x-admin.button variant="text-danger" size="sm" shape="icon" ripple="true" type="submit"
                                        title="Delete provider" data-provider-delete="{{ $provider->id }}">
                                        <i class="icon-base ri ri-delete-bin-line icon-22px" aria-hidden="true"></i>
                                    </x-admin.button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="text-center py-4">
                            <i class="icon-base ri ri-inbox-line ri-24px text-muted" data-provider-empty aria-hidden="true"></i>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@section('script')
<script>
(function () {
    var panel = document.querySelector('[data-provider-test-panel]');
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    function field(selector) {
        return panel ? panel.querySelector(selector) : null;
    }

    function text(selector, value) {
        var node = field(selector);
        if (node) node.textContent = value;
    }

    // The Test button: no spinner, one fetch, the real answer and reasoning.
    document.addEventListener('submit', function (event) {
        var form = event.target;

        if (!(form instanceof HTMLFormElement) || !form.matches('[data-provider-test-form]') || !panel) {
            return;
        }

        event.preventDefault();

        var button = form.querySelector('[data-provider-test]');
        var label = button ? button.textContent : '';
        var body = new FormData(form);
        body.append('stream', '1');

        if (button) { button.disabled = true; button.textContent = 'Testing'; }

        panel.classList.remove('d-none');
        text('[data-provider-test-state]', 'Calling the model');

        var error = field('[data-provider-test-error]');
        if (error) error.classList.add('d-none');

        fetch(form.action, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: body,
            credentials: 'same-origin'
        })
        .then(function (response) { return response.json(); })
        .then(function (result) {
            if (button) { button.disabled = false; button.textContent = label; }

            var state = field('[data-provider-test-state]');
            if (state) {
                state.textContent = result.ok ? 'Answered' : 'Failed';
                state.className = 'badge ' + (result.ok ? 'bg-label-success' : 'bg-label-danger');
            }

            text('[data-provider-model-label]', (result.provider || '') + ' / ' + (result.model || ''));
            text('[data-provider-test-latency]', (result.latency_ms || 0) + ' ms');

            if (!result.ok && error) {
                error.textContent = result.error || 'The provider did not answer.';
                error.classList.remove('d-none');
            }

            var reasoning = field('[data-provider-test-reasoning]');
            var note = field('[data-provider-test-reasoning-note]');
            if (result.reasoning) {
                if (reasoning) reasoning.textContent = result.reasoning;
                if (note) note.textContent = '';
            } else {
                if (reasoning) reasoning.textContent = 'This model did not return a reasoning field.';
                if (note) note.textContent = 'No reasoning/reasoning_content in the response';
            }

            var deltas = Array.isArray(result.stream) ? result.stream : [];
            text('[data-provider-test-stream]', deltas.length ? deltas.join('') : 'No stream deltas (buffered response).');
            text('[data-provider-test-response]', result.answer || '(empty answer)');
            text('[data-provider-test-raw]', JSON.stringify(result.raw || result, null, 2).slice(0, 20000));
        })
        .catch(function (failure) {
            if (button) { button.disabled = false; button.textContent = label; }
            text('[data-provider-test-state]', 'Failed');
            if (error) {
                error.textContent = 'Request failed: ' + failure.message;
                error.classList.remove('d-none');
            }
        });
    });

    // The in-row Model dropdown saves like the order status dropdown: one
    // change, one JSON POST, a toast, then a reload.
    document.addEventListener('change', function (event) {
        var select = event.target;

        if (!(select instanceof HTMLSelectElement) || !select.matches('.provider-model-form .row-status-select')) {
            return;
        }

        var form = select.closest('form');
        var status = form.querySelector('[data-provider-model-status]');
        var body = new FormData(form);

        select.disabled = true;
        if (status) { status.textContent = 'Saving'; status.classList.remove('d-none'); }

        function restore() {
            select.disabled = false;
            if (status) status.classList.add('d-none');
        }

        fetch(form.action, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: body,
            credentials: 'same-origin'
        })
        .then(function (response) { return response.json(); })
        .then(function (result) {
            if (result && result.status === 'success') {
                if (typeof showLiveToast === 'function') showLiveToast('success', 'Success', result.message);
                setTimeout(function () { window.location.reload(); }, 900);
            } else {
                restore();
                if (typeof showLiveToast === 'function') showLiveToast('error', 'Error', (result && result.message) || 'Could not save the model.');
            }
        })
        .catch(function () {
            restore();
            if (typeof showLiveToast === 'function') showLiveToast('error', 'Error', 'Could not save the model.');
        });
    });
})();
</script>
@endsection
