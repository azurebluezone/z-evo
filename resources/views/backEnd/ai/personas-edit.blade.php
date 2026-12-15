@extends('backEnd.layouts.app')
@section('title', 'Edit AI Persona')
@section('content')
@include('backEnd.ai.partials.loading')
<div data-ai-admin-page="personas-edit">
    @if(session('persona_test'))
    @php($probe = session('persona_test'))
    <div class="card mb-4" data-persona-test-result>
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="mb-0">Test result: {{ $probe['key'] }} v{{ $probe['version'] }}</h5>
            <span class="badge {{ $probe['error'] ? 'bg-label-danger' : 'bg-label-success' }}">
                {{ $probe['error'] ? 'Failed' : $probe['latency_ms'].' ms' }}
            </span>
        </div>
        <div class="card-body">
            <div class="mb-3"><span class="badge bg-label-info me-2">Question</span>{{ $probe['question'] }}</div>
            @if($probe['error'])
            <div class="alert alert-danger mb-3" data-persona-test-error>{{ $probe['error'] }}</div>
            @else
            <div class="alert alert-success mb-3" data-persona-test-answer>{{ $probe['answer'] }}</div>
            @endif
            <details>
                <summary>System prompt sent</summary>
                <pre class="small mb-0 mt-2" data-persona-test-prompt>{{ $probe['prompt'] }}</pre>
            </details>
        </div>
    </div>
    @endif

    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="mb-0">Edit persona {{ $persona->key }} v{{ $persona->version }}</h5>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge {{ $persona->status === 'published' ? 'bg-label-success' : 'bg-label-warning' }}">{{ ucfirst($persona->status) }}</span>
                <span class="badge bg-label-success" data-persona-ethics>Ethics locked</span>
                <x-admin.button variant="outline-secondary" size="sm" href="{{ route('admin.ai.personas.index') }}">All versions</x-admin.button>
            </div>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.ai.personas.update', $persona) }}" class="row g-3" data-persona-edit-form>
                @csrf
                <div class="col-12 col-md-3">
                    <label class="form-label" for="persona-key">Key</label>
                    <input type="text" class="form-control" id="persona-key" name="key" value="{{ old('key', $persona->key) }}" required>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label" for="persona-name">Name</label>
                    <input type="text" class="form-control" id="persona-name" name="name" value="{{ old('name', $persona->name) }}" required>
                </div>
                <div class="col-12 col-md-2">
                    <label class="form-label" for="persona-tone">Tone</label>
                    <input type="text" class="form-control" id="persona-tone" name="tone" value="{{ old('tone', $persona->tone) }}" required>
                </div>
                <div class="col-12 col-md-2">
                    <label class="form-label" for="persona-locale">Locale</label>
                    <input type="text" class="form-control" id="persona-locale" name="locale" value="{{ old('locale', $persona->locale) }}" required>
                </div>
                <div class="col-12 col-md-2 d-flex align-items-end">
                    <x-admin.button type="submit" class="w-100">Save draft</x-admin.button>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label" for="persona-rules">Brand rules</label>
                    <textarea class="form-control" id="persona-rules" name="brand_rules" rows="3">{{ old('brand_rules', $persona->brand_rules) }}</textarea>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label" for="persona-banned">Banned claims</label>
                    <textarea class="form-control" id="persona-banned" name="banned_claims" rows="3">{{ old('banned_claims', $persona->banned_claims) }}</textarea>
                </div>
                <div class="col-12">
                    <label class="form-label" for="persona-edit-prompt">System prompt</label>
                    <textarea class="form-control d-none" id="persona-edit-prompt" name="system_prompt">{{ old('system_prompt', $persona->system_prompt) }}</textarea>
                    <div
                        id="persona-edit-prompt-editor"
                        class="js-quill-editor"
                        data-quill-theme="snow"
                        data-quill-toolbar-preset="full"
                        data-quill-target="#persona-edit-prompt"
                        data-quill-placeholder="Write the persona instructions..."
                        data-quill-initial-html="{{ e((string) old('system_prompt', $persona->system_prompt)) }}"
                        style="min-height: 220px;"></div>
                </div>
            </form>

            <div class="d-flex flex-wrap gap-2 mt-3">
                <form method="POST" action="{{ route('admin.ai.personas.test', $persona) }}" class="d-flex gap-2" data-test-persona="{{ $persona->id }}">
                    @csrf
                    <input type="text" class="form-control" name="question" placeholder="Ask this persona" style="min-width: 240px">
                    <x-admin.button variant="outline-primary" type="submit">Test</x-admin.button>
                </form>
                @if($persona->status !== 'published')
                <form method="POST" action="{{ route('admin.ai.personas.publish', $persona) }}">
                    @csrf
                    <input type="hidden" name="confirm" value="1">
                    <x-admin.button variant="outline-success" type="submit">Publish v{{ $persona->version }}</x-admin.button>
                </form>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
