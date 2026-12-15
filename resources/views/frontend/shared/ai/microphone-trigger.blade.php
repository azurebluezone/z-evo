@php
    $aiVariant = $aiVariant ?? 'classic';
    $enabled = $enabled ?? false;
    $triggerClass = $aiVariant === 'fm' ? 'fm-ai-icon-btn ai-inline-btn' : 'icon ai-classic-trigger';
    $triggerIcon = $aiVariant === 'fm' ? 'bi bi-mic-fill' : 'las la-microphone';
@endphp
@if($enabled)
    <button type="button" class="{{ $triggerClass }}" data-ai-voice aria-label="Search with voice" title="Search with voice">
        <i class="{{ $triggerIcon }}" aria-hidden="true"></i>
    </button>
@endif
