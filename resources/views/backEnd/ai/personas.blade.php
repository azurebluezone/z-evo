@extends('backEnd.layouts.app')
@section('title', 'AI Personas')
@section('content')
@include('backEnd.ai.partials.loading')
<div data-ai-admin-page="personas">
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

    {{-- The add form lives on its own page (admin.ai.personas.create), so this
         screen stays a pure list of versions. --}}
    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="mb-0">AI personas</h5>
            <div class="d-flex flex-wrap align-items-center gap-2" data-page-actions>
                <span class="badge bg-label-success" data-persona-ethics>Ethics locked</span>
                @can('ai-persona-manage')
                <x-admin.button variant="primary" size="sm" ripple="true" href="{{ url('admin/ai/personas/create') }}" data-persona-create>
                    <i class="icon-base ri ri-add-line icon-16px me-1" aria-hidden="true"></i>Add persona
                </x-admin.button>
                @endcan
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="mb-0">All versions</h5>
            {{-- The assistant loads this row. An empty badge tells the admin
                 that only the immutable ethics block is active. --}}
            <span class="badge {{ $current ? 'bg-label-success' : 'bg-label-secondary' }}" data-persona-current>
                {{ $current ? 'Current: '.$current->key.' v'.$current->version : 'No published persona' }}
            </span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr><th>Key</th><th>Version</th><th>Name</th><th>Tone / locale</th><th>Status</th><th>Prompt</th><th>Actions</th></tr>
                </thead>
                <tbody>
                    @forelse($personas as $persona)
                    <tr data-persona-row="{{ $persona->id }}">
                        <td><code>{{ $persona->key }}</code></td>
                        <td>v{{ $persona->version }}</td>
                        <td>{{ $persona->name }}</td>
                        <td>{{ $persona->tone }} / {{ $persona->locale }}</td>
                        <td>
                            <span class="badge {{ $persona->status === 'published' ? 'bg-label-success' : ($persona->status === 'archived' ? 'bg-label-secondary' : 'bg-label-warning') }}">
                                {{ ucfirst($persona->status) }}
                            </span>
                        </td>
                        <td>
                            <details>
                                <summary>Preview</summary>
                                <pre class="small mb-0 mt-2">{{ $persona->preview() }}</pre>
                            </details>
                        </td>
                        <td>
                            <div class="d-flex flex-column gap-2">
                                <x-admin.button variant="outline-secondary" size="sm" href="{{ route('admin.ai.personas.edit', $persona) }}" data-edit-persona="{{ $persona->id }}">Edit</x-admin.button>
                                <form method="POST" action="{{ route('admin.ai.personas.test', $persona) }}" class="d-flex gap-1" data-test-persona="{{ $persona->id }}">
                                    @csrf
                                    <input type="text" class="form-control form-control-sm" name="question" placeholder="Ask this persona" style="min-width: 170px">
                                    <x-admin.button variant="outline-primary" size="sm" type="submit">Test</x-admin.button>
                                </form>
                                @if($persona->status !== 'published')
                                <form method="POST" action="{{ route('admin.ai.personas.publish', $persona) }}">
                                    @csrf
                                    <input type="hidden" name="confirm" value="1">
                                    <x-admin.button variant="outline-success" size="sm" type="submit" class="w-100">Publish v{{ $persona->version }}</x-admin.button>
                                </form>
                                @else
                                <span class="badge bg-label-success">Current</span>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="text-center py-4"><i class="icon-base ri ri-inbox-line ri-24px text-muted" aria-hidden="true"></i></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
