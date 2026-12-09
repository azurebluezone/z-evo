@extends('backEnd.layouts.app')
@section('title','Customer Manage')

@section('content')
{{-- Customer totals live in the shared admin header
     (backEnd/partials/stat-grid). They used to be counted from the ten
     rows of the current paginator page, so "Active" changed when the
     admin pressed Next. The header queries the whole table once. --}}

<!-- Customer List -->
<div class="card rounded-0">
    <div class="card-header header-elements" data-admin-header>
        <h5 class="mb-0">Manage Customers</h5>
        <div class="card-header-elements ms-auto">
            @include('backEnd.partials.search-form', [
                'action' => route('customers.index'),
                'placeholder' => 'Search phone or name',
                'label' => 'Search customers',
            ])
        </div>
    </div>
    <div class="card-body p-0">
        {{-- Shared grid: columns and endpoint only (see backEnd/partials/datatable). --}}
        @include('backEnd.partials.datatable', [
            'id'      => 'customerTable',
            'url'     => route('customers.datatable'),
            'title'   => 'Customers',
            'empty'   => 'No customers yet.',
            'search' => false,
            'params'  => ['keyword' => request('keyword')],
            'order'   => [[1, 'asc']],
            'columns' => [
                ['label' => 'SL', 'orderable' => false, 'searchable' => false],
                ['label' => 'Customer'],
                ['label' => 'Phone'],
                ['label' => 'Email'],
                ['label' => 'Status'],
                ['label' => 'Actions', 'orderable' => false, 'class' => 'text-end'],
            ],
        ])
    </div>{{-- /card-body --}}
</div>{{-- /card rounded-0 --}}

@endsection
