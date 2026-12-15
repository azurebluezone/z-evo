@php
    $aiTemplate = $aiTemplate ?? 'classic';
    $aiTextEnabled = $aiTextEnabled ?? false;
    $aiVoiceEnabled = $aiVoiceEnabled ?? false;
    $aiVisualEnabled = $aiVisualEnabled ?? false;
@endphp
@if($aiTextEnabled || $aiVoiceEnabled || $aiVisualEnabled)
<section class="ai-search-panel" data-ai-root data-ai-template="{{ $aiTemplate }}" @if($aiVisualEnabled) data-ai-visual-endpoint="{{ $aiVisualUploadUrl ?? '' }}" @endif aria-label="AI product search" hidden>
    <div class="ai-search-panel__bar">
        <strong>AI search</strong>
        <button type="button" class="ai-search-panel__close" data-ai-close aria-label="Close AI search">Close</button>
    </div>
    <p class="ai-search-panel__status" data-ai-status role="status" aria-live="polite">Ready when you are.</p>
    <p class="ai-search-panel__answer" data-ai-answer></p>
    <div class="ai-search-panel__chips" data-ai-chips></div>
    <div class="ai-search-panel__cards" data-ai-cards></div>
    <label class="ai-search-panel__consent">
        <input type="checkbox" data-ai-consent>
        Share anonymous usage analytics
    </label>
    @if($aiVisualEnabled)
    <label class="ai-search-panel__consent">
        <input type="checkbox" data-ai-visual-consent>
        I agree to send this photo for visual matching
    </label>
    <img class="ai-visual-preview" data-ai-visual-preview alt="" hidden>
    <p class="ai-search-panel__status" data-ai-visual-status role="status" aria-live="polite"></p>
    @endif
    <div class="ai-search-panel__actions">
        <button type="button" data-ai-cancel hidden>Cancel</button>
        <button type="button" data-ai-retry hidden>Retry</button>
    </div>
</section>
<div class="ai-voice-dialog" data-ai-voice-panel role="dialog" aria-modal="true" aria-labelledby="aiVoiceTitle" hidden>
    <h2 id="aiVoiceTitle">Voice search</h2>
    <p>Speak your search, then edit the transcript before searching.</p>
    <button type="button" data-ai-voice-start>Start listening</button>
    <label for="aiVoiceTranscript">Transcript</label>
    <input id="aiVoiceTranscript" type="text" data-ai-transcript maxlength="500" autocomplete="off">
    <p data-ai-voice-status role="status" aria-live="polite"></p>
    <div class="ai-voice-dialog__actions">
        <button type="button" data-ai-voice-submit>Search</button>
        <button type="button" data-ai-voice-close>Cancel</button>
    </div>
</div>
@endif
