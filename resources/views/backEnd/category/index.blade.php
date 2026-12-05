@extends('backEnd.layouts.app')
@section('title','Category Manage')

@section('content')
<!-- Forms needed for external triggering -->
<form id="categoriesHomePageSetOnlyForm" method="post" action="{{ route('categories.home-page-set-only') }}" class="d-none">
    @csrf
</form>
<form id="categoriesBulkDeleteForm" method="post" action="{{ route('categories.bulk-destroy') }}" class="d-none">
    @csrf
</form>

<div class="card rounded-0">
    <div class="card-header d-flex justify-content-between align-items-center bg-white border-bottom py-3">
        <h5 class="mb-0 text-uppercase fw-bold">Manage Categories</h5>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <form method="post" action="{{ route('settings.toggle-top-categories-section') }}" class="m-0">
                @csrf
                <div class="form-check form-switch custom-switch-sharp m-0">
                    <input type="checkbox" class="form-check-input js-auto-submit" {{ (isset($generalSetting) && (int) $generalSetting->home_page_top_categories_section === 1) ? 'checked' : '' }}>
                    <label class="form-check-label fw-semibold">Home Section</label>
                </div>
            </form>

            <x-admin.button variant="outline-warning" shape="square" ripple="true" type="submit" form="categoriesHomePageSetOnlyForm">
                <i class="ri ri-home-gear-line"></i> Set Home (2)
            </x-admin.button>

            <x-admin.button variant="outline-danger" shape="square" ripple="true" type="submit" form="categoriesBulkDeleteForm" class="delete-confirm">
                <i class="ri ri-delete-bin-line"></i> Bulk Delete
            </x-admin.button>

            <x-admin.button variant="primary" shape="square" ripple="true" href="{{ route('categories.create') }}">
                <i class="ri ri-add-line"></i> Create New
            </x-admin.button>
        </div>
    </div>

  <div class="card-body p-0">
        <div class="category-list-toolbar bg-light px-3 py-2 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span class="text-muted small">Search categories</span>
            <form class="d-flex align-items-center gap-2" method="get" action="{{ route('categories.index') }}">
                <input type="text" name="keyword" class="form-control form-control-sm rounded-0" placeholder="Search category name" value="{{ request('keyword') }}" style="max-width: 220px;">
                <x-admin.button variant="info" shape="square" size="sm" type="submit">Search</x-admin.button>
            </form>
        </div>

        {{-- Shared grid: columns and endpoint only (see backEnd/partials/datatable). --}}
        @include('backEnd.partials.datatable', [
            'id'      => 'categoryTable',
            'url'     => route('category.datatable'),
            'title'   => 'Departments',
            'empty'   => 'No departments yet.',
            'search'  => false,
            'params'  => ['keyword' => request('keyword')],
            'order'   => [[1, 'asc']],
            'columns' => [
                ['label' => '', 'orderable' => false, 'searchable' => false],
                ['label' => 'Name'],
                ['label' => 'Image', 'orderable' => false],
                ['label' => 'Home'],
                ['label' => 'Status'],
                ['label' => 'Action', 'orderable' => false, 'class' => 'text-end'],
            ],
        ])

</div>

@endsection
