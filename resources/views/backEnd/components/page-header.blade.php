{{--
    backEnd::page-header

    The one heading block for an admin screen.

    Props
        title    string  visible page title
        subtitle string  optional one-line context. Leave it out unless it
                         says something the screen cannot show any other way;
                         a sentence that repeats the title is noise.

    The default slot takes the page actions (buttons/links) and sits on the
    right. Using this component means a page does not hand-roll its own header
    card, so every admin screen shares one spacing, alignment and responsive
    wrap.
--}}
@props([
    'title' => '',
    'subtitle' => null,
])

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4" data-admin-header {{ $attributes }}>
    <div class="d-flex flex-wrap align-items-baseline gap-2">
        <h4 class="mb-0">{{ $title }}</h4>
        @if (filled($subtitle))
            <span class="text-muted small" data-admin-subtitle>{{ $subtitle }}</span>
        @endif
    </div>
    @if (! $slot->isEmpty())
        <div class="d-flex flex-wrap align-items-center gap-2">{{ $slot }}</div>
    @endif
</div>
