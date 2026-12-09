@extends('backEnd.layouts.app')
@section('title','Brand Manage')

@section('content')

<div class="card rounded-0">
    <div class="card-header header-elements" data-admin-header>
        <h5 class="mb-0">Manage Brands</h5>
        <div class="card-header-elements ms-auto">

            @if(isset($generalSetting) && $generalSetting->home_page_brands_section == 1)
            <form method="post" action="{{route('settings.toggle-brands-section')}}" class="d-inline mb-0">
                @csrf
                <x-admin.button variant="outline-danger" shape="square" ripple="true" class="change-confirm" type="button" title="Brands section is visible on home page">
                    <i class="ri ri-eye-off-line me-1"></i> Hide from Home
                </x-admin.button>
            </form>
            @else
            <form method="post" action="{{route('settings.toggle-brands-section')}}" class="d-inline mb-0">
                @csrf
                <x-admin.button variant="outline-success" shape="square" ripple="true" class="change-confirm" type="button" title="Brands section is hidden from home page">
                    <i class="ri ri-eye-line me-1"></i> Show on Home
                </x-admin.button>
            </form>
            @endif

            @include('backEnd.partials.search-form', [
                'action' => route('brands.index'),
                'placeholder' => 'Search brand name',
                'label' => 'Search brands',
            ])
            <x-admin.button variant="primary" shape="square" ripple="true" href="{{ route('brands.create') }}">
                <i class="ri ri-add-line me-1"></i> Create Brand
            </x-admin.button>
        </div>
    </div>

    <div class="card-body p-0">

        {{-- Shared grid: columns and endpoint only (see backEnd/partials/datatable). --}}
        @include('backEnd.partials.datatable', [
            'id'      => 'brandTable',
            'url'     => route('brand.datatable'),
            'title'   => 'Brands',
            'empty'   => 'No brands yet.',
            'search'  => false,
            'params'  => ['keyword' => request('keyword')],
            'order'   => [[1, 'asc']],
            'columns' => [
                ['label' => 'SL', 'orderable' => false, 'searchable' => false, 'width' => '5%'],
                ['label' => 'Name', 'width' => '25%'],
                ['label' => 'Image', 'orderable' => false, 'width' => '15%'],
                ['label' => 'Status', 'width' => '10%'],
                ['label' => 'Action', 'orderable' => false, 'class' => 'text-end', 'width' => '15%'],
            ],
        ])
    </div>
</div>
@endsection
