@extends('backEnd.layouts.app')
@section('title','Product Price Manage')
@section('content')
<div class="container-fluid">

    <div class="card rounded-0 mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 bg-white border-bottom py-3">
            <div>
                <h5 class="mb-0 text-uppercase fw-bold">Product Price Manage</h5>
                <div class="text-muted small mt-1" data-admin-subtitle>Update product prices without opening each product.</div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <x-admin.button variant="primary" shape="square" href="{{ route('products.create') }}">
                    <i class="ri ri-add-line me-1"></i> Add Product
                </x-admin.button>
            </div>
        </div>
    </div>
   <div class="row">
    <div class="col-12">
        <div class="card">
            <form action="{{route('products.price_update')}}" method="POST">
                @csrf
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table nowrap w-100">
                    <thead>
                        <tr>
                            <th style="width:5%">SL</th>
                            <th style="width:50%">Name</th>
                            <th style="width:15%">Old Price</th>
                            <th style="width:15%">New Price</th>
                            <th style="width:15%">Stock</th>
                        </tr>
                    </thead>

                    <tbody>
                        @foreach($products as $key=>$value)
                        <tr>
                            <td>{{$loop->iteration}}</td>
                            <input type="hidden" value="{{$value->id}}" name="ids[]">
                            <td>{{$value->name}}</td>
                            <td><input value="{{$value->old_price}}" name="old_price[]"></td>
                            <td><input value="{{$value->new_price}}" name="new_price[]"></td>
                            <td><input value="{{$value->stock_on_hand}}" name="stock[]"></td>
                        </tr>
                        @endforeach
                     </tbody>
                     <tfoot>
                         <tr>
                             <td colspan="4"></td>
                             <td>
                                 <x-admin.button variant="success">Update Price</x-admin.button>
                             </td>
                         </tr>
                     </tfoot>
                    </table>
                </div>
            </div> <!-- end card body-->
            </form>
        </div> <!-- end card -->
    </div><!-- end col-->
   </div>
</div>

<script src="{{ asset('admin/assets/js/admin-page-product-price-edit.js') }}"></script>
@endsection
