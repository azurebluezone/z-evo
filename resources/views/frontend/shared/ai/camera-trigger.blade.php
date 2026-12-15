@php
    $aiVariant = $aiVariant ?? 'classic';
    $enabled = $enabled ?? false;
    $showGallery = $showGallery ?? true;
    $triggerClass = $aiVariant === 'fm' ? 'fm-ai-icon-btn ai-inline-btn' : 'icon ai-classic-trigger';
    $cameraIcon = $aiVariant === 'fm' ? 'bi bi-camera-fill' : 'las la-camera';
    $galleryIcon = $aiVariant === 'fm' ? 'bi bi-images' : 'las la-images';
@endphp
@if($enabled)
    <button type="button" class="{{ $triggerClass }}" data-ai-camera aria-label="Search with camera" title="Search with camera">
        <i class="{{ $cameraIcon }}" aria-hidden="true"></i>
    </button>
    @if($showGallery)
        <button type="button" class="{{ $triggerClass }}" data-ai-gallery aria-label="Search with a gallery photo" title="Search with a gallery photo">
            <i class="{{ $galleryIcon }}" aria-hidden="true"></i>
        </button>
    @endif
@endif
