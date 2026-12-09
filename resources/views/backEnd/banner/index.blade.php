@extends('backEnd.layouts.app')
@section('title','Banner Manage')

@push('css')
<link rel="stylesheet" href="{{ asset('admin/assets/css/admin-page-banner-index.css') }}">
@endpush

@section('content')
<div class="card rounded-0">
    <div class="card-header header-elements" data-admin-header>
        <h5 class="mb-0">Manage Banners</h5>
        <div class="card-header-elements ms-auto">
            @include('backEnd.partials.search-form', [
                'action' => route('banners.index'),
                'placeholder' => 'Search banner or category',
                'label' => 'Search banners',
            ])
            <x-admin.button variant="primary" shape="square" ripple="true" href="{{ route('banners.create') }}">
                <i class="ri ri-add-line me-1"></i> Create Banner
            </x-admin.button>
        </div>
    </div>

    <div class="card-body p-0">

        {{-- Shared grid: columns and endpoint only (see backEnd/partials/datatable). --}}
        @include('backEnd.partials.datatable', [
            'id'      => 'bannerTable',
            'url'     => route('banner.datatable'),
            'title'   => 'Banners',
            'empty'   => 'No banners yet.',
            'search'  => false,
            'params'  => ['keyword' => request('keyword')],
            'order'   => [[1, 'desc']],
            'columns' => [
                ['label' => 'SL', 'orderable' => false, 'searchable' => false, 'width' => '5%'],
                ['label' => 'Category', 'width' => '25%'],
                ['label' => 'Media', 'orderable' => false, 'width' => '20%'],
                ['label' => 'Status', 'width' => '10%'],
                ['label' => 'Action', 'orderable' => false, 'class' => 'text-end', 'width' => '12%'],
            ],
        ])
</div>
@endsection
