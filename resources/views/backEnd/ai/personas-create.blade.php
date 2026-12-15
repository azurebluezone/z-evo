@extends('backEnd.layouts.app')
@section('title', 'Add AI Persona')
@section('content')
@include('backEnd.ai.partials.loading')
{{-- Add persona is a separate screen from the list. It reuses the same fields
     and Quill editor as personas-edit.blade.php so both forms behave alike. --}}
<div data-ai-admin-page="personas-create">
    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="mb-0">Add persona</h5>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge bg-label-success" data-persona-ethics>Ethics locked</span>
                <x-admin.button variant="outline-secondary" size="sm" href="{{ route('admin.ai.personas.index') }}" data-persona-back>All versions</x-admin.button>
            </div>
        </div>
        <div class="card-body">
            @if($errors->any())
            <div class="alert alert-danger" data-persona-form-errors>
                {{ $errors->first() }}
            </div>
            @endif
            <form method="POST" action="{{ route('admin.ai.personas.store') }}" class="row g-3" data-persona-create-form>
                @csrf
                <div class="col-12 col-md-3">
                    <x-admin.input name="key" label="Key" id="persona-key" :value="old('key')" required />
                </div>
                <div class="col-12 col-md-3">
                    <x-admin.input name="name" label="Name" id="persona-name" :value="old('name')" required />
                </div>
                <div class="col-12 col-md-2">
                    <x-admin.input name="tone" label="Tone" id="persona-tone" :value="old('tone', 'helpful')" required />
                </div>
                <div class="col-12 col-md-2">
                    <x-admin.input name="locale" label="Locale" id="persona-locale" :value="old('locale', 'en')" required />
                </div>
                <div class="col-12 col-md-2 d-flex align-items-end">
                    <x-admin.button type="submit" class="w-100">Save draft</x-admin.button>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label" for="persona-rules">Brand rules</label>
                    <textarea class="form-control" id="persona-rules" name="brand_rules" rows="3">{{ old('brand_rules') }}</textarea>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label" for="persona-banned">Banned claims</label>
                    <textarea class="form-control" id="persona-banned" name="banned_claims" rows="3">{{ old('banned_claims') }}</textarea>
                </div>
                <div class="col-12">
                    <label class="form-label" for="persona-prompt">System prompt</label>
                    <textarea class="form-control d-none" id="persona-prompt" name="system_prompt">{{ old('system_prompt') }}</textarea>
                    <div
                        id="persona-prompt-editor"
                        class="js-quill-editor"
                        data-quill-theme="snow"
                        data-quill-toolbar-preset="full"
                        data-quill-target="#persona-prompt"
                        data-quill-placeholder="Write the persona instructions..."
                        data-quill-initial-html="{{ e((string) old('system_prompt')) }}"
                        style="min-height: 220px;"></div>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
