@extends('backEnd.layouts.app')
@section('title', 'Order Board')

@section('content')
<div class="container-fluid">

    <div class="card rounded-0 mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 bg-white border-bottom py-3">
            <div>
                <h5 class="mb-0 text-uppercase fw-bold">Order Board</h5>
                <div class="text-muted small mt-1" data-admin-subtitle>Drag orders between status columns; the database is the truth.</div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
<x-admin.button variant="outline-secondary" shape="square" ripple="true" href="{{ route('admin.orders', ['slug' => 'all']) }}">
                        <i class="ri ri-list-check me-1"></i> List view
                    </x-admin.button>
            </div>
        </div>
    </div>
    {{--
        The library builds the boards itself from the JSON below, so the markup
        here is an empty host. A card's column is its order_status in the
        database: after a drag the save endpoint answers with the column the
        order is really in, and the browser moves the card back if that is not
        where it was dropped. The DOM is never treated as the truth.
    --}}
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <div id="kanbanBoard" class="kanban-scroll"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<link rel="stylesheet" href="{{ asset('admin/assets/css/admin-page-order-board.css') }}">
@endsection

@push('script')
<script src="{{ asset('admin/assets/vendor/libs/hammer/hammer.js') }}"></script>
<script src="{{ asset('admin/assets/vendor/libs/jkanban/jkanban.js') }}"></script>
<div class="d-none" data-order-board="{{ json_encode(['moveUrl' => route('admin.order.board.move'),'processUrl' => route('admin.order.process', ['invoice_id' => 'x']),'boards' => $boardData]) }}"></div>
<script src="{{ asset('admin/assets/js/admin-page-order-board.js') }}"></script>
@endpush
