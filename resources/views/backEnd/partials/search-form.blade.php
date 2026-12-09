{{--
    backEnd/partials/search-form — one search box for every admin list screen.

    The Materialize template's input-group: a search icon, a fluid field and the
    primary Search button. The group stays on one line on phones; the card
    header stacks above it. Pass hidden filters when the screen uses them.

    Usage
        @include('backEnd.partials.search-form', [
            'action'      => route('customers.index'),
            'placeholder' => 'Search phone or name',
            'label'       => 'Search customers',
            'hidden'      => ['status' => request('status')],
        ])

    Props
        action      string  form target (default: current URL)
        placeholder string  field placeholder
        label       string  aria-label for the field (default: placeholder)
        name        string  query key (default: keyword)
        value       mixed   current value (default: request(name))
        hidden      array   extra query values kept across the search
--}}
@php
    $searchAction = $action ?? url()->current();
    $searchName = $name ?? 'keyword';
    $searchValue = $value ?? request($searchName);
    $searchPlaceholder = $placeholder ?? 'Search';
    $searchLabel = $label ?? $searchPlaceholder;
    $searchHidden = $hidden ?? [];
@endphp

<form method="get" action="{{ $searchAction }}" class="admin-search-form" role="search" data-admin-search>
    @foreach ($searchHidden as $hiddenName => $hiddenValue)
        @if (! is_null($hiddenValue) && $hiddenValue !== '')
            <input type="hidden" name="{{ $hiddenName }}" value="{{ $hiddenValue }}">
        @endif
    @endforeach

    <div class="input-group admin-search">
        <span class="input-group-text" aria-hidden="true"><i class="ri ri-search-line"></i></span>
        <input type="search"
               name="{{ $searchName }}"
               value="{{ $searchValue }}"
               class="form-control"
               placeholder="{{ $searchPlaceholder }}"
               aria-label="{{ $searchLabel }}"
               autocomplete="off">
        <button class="btn btn-primary" type="submit">Search</button>
    </div>
</form>
