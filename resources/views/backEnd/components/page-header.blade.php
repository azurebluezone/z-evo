{{--
    backEnd::page-header

    The one heading block for an admin screen that is not wrapped in its own
    card. It prints the title and the page actions only. A subtitle is not
    supported: secondary lines under a heading are what the admin UI sweep
    removes, so context belongs in the screen itself.

    Props
        title    string  visible page title

    The default slot takes the page actions (buttons/links) and sits on the
    right. Using this component means a page does not hand-roll its own header
    row, so every admin screen shares one spacing, alignment and responsive
    wrap.
--}}
@props([
    'title' => '',
])

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4" data-admin-header {{ $attributes }}>
    <h4 class="mb-0">{{ $title }}</h4>
    @if (! $slot->isEmpty())
        <div class="d-flex flex-wrap align-items-center gap-2">{{ $slot }}</div>
    @endif
</div>
