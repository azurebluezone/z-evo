@extends('backEnd.layouts.app')
@section('title','Coupon Manage')

@section('content')

<div class="card rounded-0">
    <div class="card-header header-elements" data-admin-header>
        <h5 class="mb-0">Manage Coupons</h5>
        <div class="card-header-elements ms-auto">
            @include('backEnd.partials.search-form', [
                'action' => route('coupons.index'),
                'placeholder' => 'Search coupon code',
                'label' => 'Search coupons',
            ])
            <x-admin.button variant="primary" shape="square" ripple="true" href="{{ route('coupons.create') }}">
                <i class="ri ri-add-line me-1"></i> Create Coupon
            </x-admin.button>
        </div>
    </div>

    <div class="card-body p-0">

        {{-- Shared grid: columns and endpoint only (see backEnd/partials/datatable). --}}
        @include('backEnd.partials.datatable', [
            'id'      => 'couponTable',
            'url'     => route('coupon.datatable'),
            'title'   => 'Coupons',
            'empty'   => 'No coupons yet.',
            'search' => false,
            'params'  => ['keyword' => request('keyword')],
            'order'   => [[1, 'desc']],
            'columns' => [
                ['label' => 'SL', 'orderable' => false, 'searchable' => false, 'width' => '5%'],
                ['label' => 'Code', 'width' => '15%'],
                ['label' => 'Type', 'width' => '10%'],
                ['label' => 'Value', 'orderable' => false, 'width' => '10%'],
                ['label' => 'Min', 'orderable' => false, 'width' => '10%'],
                ['label' => 'Max', 'orderable' => false, 'width' => '10%'],
                ['label' => 'Start', 'orderable' => false, 'width' => '10%'],
                ['label' => 'End', 'orderable' => false, 'width' => '10%'],
                ['label' => 'Status', 'width' => '10%'],
                ['label' => 'Action', 'orderable' => false, 'class' => 'text-end', 'width' => '15%'],
            ],
        ])
    </div>
</div>
@endsection
