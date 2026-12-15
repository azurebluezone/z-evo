@extends('backEnd.layouts.app')
@section('title', 'Background Removal')

@section('content')
<div id="bgRemovePage">
    <div class="card rounded-0 mb-4">
        <div class="card-header header-elements" data-admin-header>
            <h5 class="mb-0">Background Removal</h5>
            <div class="card-header-elements ms-auto">
                <x-admin.button variant="outline-secondary" shape="square" ripple="true" href="{{ route('admin.removal-settings.index') }}">
                    <i class="ri ri-list-settings-line me-1"></i> Removal Settings
                </x-admin.button>
                <x-admin.button variant="outline-secondary" shape="square" ripple="true" href="{{ route('admin.media.index') }}">
                    <i class="ri ri-image-line me-1"></i> Library
                </x-admin.button>
            </div>
        </div>
    </div>

    <div class="card rounded-0 mb-4">
        <div class="card-header border-bottom">
            <h5 class="card-title mb-0 fw-semibold">Upload image</h5>
        </div>
        <div class="card-body">
            @if(! $gdReady)
                <div class="alert alert-danger">Background removal is unavailable on this server.</div>
            @endif

            @if(! $settings->enabled)
                <div class="alert alert-warning">Background removal is switched off.</div>
            @endif

            <form method="POST" action="{{ route('admin.background-removal.import') }}" enctype="multipart/form-data" data-bgremove-upload-form>
                @csrf
                <div class="row g-4 align-items-end">
                    <div class="col-12 col-md-8" data-media-library>
                        <x-admin.media-picker name="media_id" label="Image" />
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="d-flex flex-column gap-2">
                            <x-admin.switch name="watermark" label="Apply watermark" />
                            <x-admin.button type="submit" shape="square" class="w-100" :disabled="! $gdReady || ! $settings->enabled">
                                <span class="spinner-border spinner-border-sm me-1 d-none" data-bgremove-busy role="status" aria-hidden="true"></span>
                                <i class="ri ri-magic-line me-1"></i> Remove background
                            </x-admin.button>
                        </div>
                    </div>
                </div>

                <div class="d-none d-flex align-items-center gap-2 mt-3" data-bgremove-loader role="status" aria-live="polite">
                    <span class="spinner-border text-primary" aria-hidden="true"></span>
                    <span class="visually-hidden">Uploading and removing the background</span>
                </div>
            </form>
        </div>
    </div>

    @if($recent->isNotEmpty())
        <div class="card rounded-0">
            <div class="card-header border-bottom">
                <h5 class="card-title mb-0 fw-semibold">Recent removals</h5>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    @foreach($recent as $item)
                        <div class="col-6 col-md-3 col-lg-2">
                            <a href="{{ $item->url() }}" target="_blank" class="d-block text-decoration-none">
                                <img src="{{ $item->url() }}" alt="{{ $item->original_name }}" class="w-100 rounded border bg-dark" style="height: 96px; object-fit: contain;">
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif
</div>
@endsection

@push('js')
    <script src="{{ asset('admin/assets/js/admin-background-removal.js') }}"></script>
@endpush
