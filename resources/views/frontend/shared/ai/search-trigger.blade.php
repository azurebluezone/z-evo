@php
    $aiVariant = $aiVariant ?? 'classic';
    $enabled = $enabled ?? false;
    $triggerClass = $aiVariant === 'fm' ? 'fm-ai-icon-btn ai-inline-btn' : 'icon ai-classic-trigger';
    $triggerIcon = $aiVariant === 'fm' ? 'bi bi-stars' : 'las la-magic';
@endphp
@if($enabled)
    <button type="button" class="{{ $triggerClass }}" data-ai-text aria-label="Search with AI" title="Search with AI">
        <i class="{{ $triggerIcon }}" aria-hidden="true"></i>
    </button>
@endif
