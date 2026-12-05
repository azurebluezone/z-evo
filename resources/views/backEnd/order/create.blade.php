@extends('backEnd.layouts.app')
@section('title','Order Create')

@push('css')
<link rel="stylesheet" href="{{ asset('admin/assets/css/admin-page-order-create.css') }}">
@endpush

@section('content')
<div class="row">
    <div class="col-12">

        {{-- Page header: one title, actions on the right. --}}
        <div class="card rounded-0 mb-4">
            <div class="card-header d-flex justify-content-between align-items-center bg-white border-bottom py-3">
                <h5 class="mb-0 text-uppercase fw-bold">Order Create</h5>
                <div class="d-flex align-items-center gap-2 order-create-actions">
                    <x-admin.button variant="outline-secondary" shape="square" ripple="true" href="{{ route('admin.orders', ['slug' => 'all']) }}">
                        <i class="ri ri-arrow-left-line me-1"></i> Manage
                    </x-admin.button>
                    <form method="get" action="{{ route('admin.order.cart_clear') }}" class="d-inline" id="cartClearForm">
                        @csrf
                        <x-admin.button variant="outline-danger" shape="square" type="submit" class="delete-confirm" title="Clear the cart">
                            <i class="ri ri-delete-bin-line me-1"></i> Cart Clear
                        </x-admin.button>
                    </form>
                    <x-admin.button variant="primary" shape="square" ripple="true" type="submit" form="orderForm">
                        <i class="ri ri-save-line me-1"></i> Submit
                    </x-admin.button>
                </div>
            </div>
        </div>

        <div class="app-ecommerce">
            <form action="{{ route('admin.order.store') }}" method="POST" class="row pos_form" data-parsley-validate="" enctype="multipart/form-data" id="orderForm">
                @csrf

                {{-- 1. ORDER INFORMATION -------------------------------------- --}}
                <div class="col-12">
                    <div class="card rounded-0 mb-4">
                        <div class="card-header border-bottom">
                            <h5 class="card-title mb-0 fw-semibold">Order Information</h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-4">
                                <div class="col-12">
                                    <div class="form-floating form-floating-outline">
                                        <select id="cart_add" class="form-select rounded-0 @error('product_id') is-invalid @enderror">
                                            <option value="">Select product</option>
                                            @foreach($products as $value)
                                                <option value="{{ $value->id }}">{{ $value->name }}</option>
                                            @endforeach
                                        </select>
                                        <label for="cart_add">Products *</label>
                                    </div>
                                    @error('product_id')
                                        <div class="invalid-feedback d-block fw-semibold">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="col-12">
                                    <div class="table-responsive">
                                        <table class="table table-hover align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th style="width: 10%;">Image</th>
                                                    <th style="width: 25%;">Name</th>
                                                    <th style="width: 15%;">Quantity</th>
                                                    <th style="width: 15%;">Sell Price</th>
                                                    <th style="width: 15%;">Discount</th>
                                                    <th style="width: 15%;">Sub Total</th>
                                                    <th style="width: 10%;">Action</th>
                                                </tr>
                                            </thead>
                                            <tbody id="cartTable">
                                                @php $product_discount = 0; @endphp
                                                @foreach($cartinfo as $key => $value)
                                                    <tr>
                                                        <td><img height="30" src="{{ asset(preg_replace('/^public\//', '', $value->options->image)) }}" alt="{{ $value->name }}" /></td>
                                                        <td>{{ $value->name }}</td>
                                                        <td>
                                                            <div class="qty-cart vcart-qty">
                                                                <div class="quantity">
                                                                    <x-admin.button variant="outline-secondary" size="sm" class="minus cart_decrement" type="button" value="{{ $value->qty }}" data-id="{{ $value->rowId }}">-</x-admin.button>
                                                                    <input type="text" value="{{ $value->qty }}" readonly />
                                                                    <x-admin.button variant="outline-secondary" size="sm" class="plus cart_increment" type="button" value="{{ $value->qty }}" data-id="{{ $value->rowId }}">+</x-admin.button>
                                                                </div>
                                                            </div>
                                                        </td>
                                                        <td>{{ $value->price }}</td>
                                                        <td class="discount">
                                                            <input type="number" class="product_discount" value="{{ $value->options->product_discount }}" placeholder="0.00" data-id="{{ $value->rowId }}" />
                                                        </td>
                                                        <td>{{ ($value->price - $value->options->product_discount) * $value->qty }}</td>
                                                        <td>
                                                            <x-admin.button variant="danger" size="sm" shape="icon" class="cart_remove" type="button" data-id="{{ $value->rowId }}" aria-label="Remove">
                                                                <i class="ri ri-delete-bin-line"></i>
                                                            </x-admin.button>
                                                        </td>
                                                    </tr>
                                                    @php
                                                        $product_discount += $value->options->product_discount * $value->qty;
                                                        Session::put('product_discount', $product_discount);
                                                    @endphp
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- 2. CUSTOMER INFORMATION ----------------------------------- --}}
                <div class="col-12">
                    <div class="card rounded-0 mb-4">
                        <div class="card-header border-bottom">
                            <h5 class="card-title mb-0 fw-semibold">Customer Information</h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-4">
                                <div class="col-12 col-md-6">
                                    <div class="form-floating form-floating-outline">
                                        <input type="text" id="name" class="form-control rounded-0 @error('name') is-invalid @enderror" placeholder="Customer name" name="name" value="{{ old('name') }}" />
                                        <label for="name">Customer Name</label>
                                    </div>
                                    @error('name')
                                        <div class="invalid-feedback d-block fw-semibold">{{ $message }}</div>
                                    @enderror
                                </div>
                                <div class="col-12 col-md-6">
                                    <div class="form-floating form-floating-outline">
                                        <input type="number" id="phone" class="form-control rounded-0 @error('phone') is-invalid @enderror" placeholder="Customer number" name="phone" value="{{ old('phone') }}" />
                                        <label for="phone">Customer Number</label>
                                    </div>
                                    @error('phone')
                                        <div class="invalid-feedback d-block fw-semibold">{{ $message }}</div>
                                    @enderror
                                </div>
                                <div class="col-12">
                                    <div class="form-floating form-floating-outline">
                                        <input type="text" id="address" class="form-control rounded-0 @error('address') is-invalid @enderror" placeholder="Address" name="address" value="{{ old('address') }}" />
                                        <label for="address">Address</label>
                                    </div>
                                    @error('address')
                                        <div class="invalid-feedback d-block fw-semibold">{{ $message }}</div>
                                    @enderror
                                </div>
                                <div class="col-12 col-md-6">
                                    <div class="form-floating form-floating-outline">
                                        <select id="area" class="form-select rounded-0 @error('area') is-invalid @enderror" name="area">
                                            <option value="">Select area</option>
                                            @foreach($shippingcharge as $value)
                                                <option value="{{ $value->id }}" @selected(old('area') == $value->id)>{{ $value->name }}</option>
                                            @endforeach
                                        </select>
                                        <label for="area">Delivery Area</label>
                                    </div>
                                    @error('area')
                                        <div class="invalid-feedback d-block fw-semibold">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- 3. PAYMENT & SUMMARY -------------------------------------- --}}
                <div class="col-12">
                    <div class="card rounded-0 mb-4">
                        <div class="card-header border-bottom">
                            <h5 class="card-title mb-0 fw-semibold">Payment & Summary</h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-4">
                                <div class="col-12 col-lg-6">
                                    <div class="form-floating form-floating-outline mb-3">
                                        <input type="number" min="0" step="0.01" class="form-control rounded-0" id="pos_manual_discount" value="{{ Session::get('pos_manual_discount') ?? '' }}" placeholder="0.00">
                                        <label for="pos_manual_discount">Manual Discount</label>
                                    </div>

                                    <label for="pos_coupon_code" class="form-label fw-semibold">Coupon Code</label>
                                    <div class="input-group">
                                        <input type="text" class="form-control rounded-0" id="pos_coupon_code" value="{{ Session::get('pos_coupon_code') ?? '' }}" placeholder="Enter coupon">
                                        <x-admin.button variant="outline-primary" type="button" id="pos_apply_coupon">Apply</x-admin.button>
                                        <x-admin.button variant="outline-danger" type="button" id="pos_remove_coupon">Remove</x-admin.button>
                                    </div>
                                </div>

                                <div class="col-12 col-lg-6">
                                    <div class="table-responsive">
                                        <table class="table table-hover align-middle mb-0">
                                            <tbody id="cart_details">
                                                @php
                                                    $subtotal = Cart::instance('pos_shopping')->subtotal();
                                                    $subtotal = str_replace(',', '', $subtotal);
                                                    $subtotal = str_replace('.00', '', $subtotal);
                                                    $shipping = Session::get('pos_shipping');
                                                    $total_discount = (Session::get('pos_manual_discount') ?? 0) + (Session::get('pos_coupon_discount') ?? 0) + (Session::get('product_discount') ?? 0);
                                                @endphp
                                                <tr>
                                                    <td>Sub Total</td>
                                                    <td class="text-end">{{ $subtotal }}</td>
                                                </tr>
                                                <tr>
                                                    <td>Shipping Fee</td>
                                                    <td class="text-end">{{ $shipping }}</td>
                                                </tr>
                                                <tr>
                                                    <td>Discount</td>
                                                    <td class="text-end">{{ $total_discount }}</td>
                                                </tr>
                                                <tr class="border-top">
                                                    <td><strong>Total</strong></td>
                                                    <td class="text-end"><strong>{{ ($subtotal + $shipping) - $total_discount }}</strong></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12">
                    <div class="card rounded-0 mb-4 admin-note-card">
                        <div class="card-header border-bottom">
                            <h5 class="card-title mb-0 fw-semibold">Admin Note</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-floating form-floating-outline">
                                <textarea class="form-control rounded-0" name="admin_note" id="adminNote" placeholder="Internal note about this order" style="height: 100px">{{ old('admin_note') }}</textarea>
                                <label for="adminNote">Admin Note</label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 d-flex flex-wrap justify-content-end gap-2 mb-4">
                    <x-admin.button variant="outline-secondary" shape="square" type="reset">Reset</x-admin.button>
                    <x-admin.button variant="success" shape="square" type="submit">
                        <i class="ri ri-save-line me-1"></i> Order Submit
                    </x-admin.button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('script')
<div class="d-none" data-cart-urls="{{ json_encode(['cart_content' => route('admin.order.cart_content'),'cart_details' => route('admin.order.cart_details'),'cart_increment' => route('admin.order.cart_increment'),'cart_decrement' => route('admin.order.cart_decrement'),'cart_remove' => route('admin.order.cart_remove'),'cart_shipping' => route('admin.order.cart_shipping'),'cart_add' => route('admin.order.cart_add'),'cart_extra_discount' => route('admin.order.cart_extra_discount'),'cart_apply_coupon' => route('admin.order.cart_apply_coupon'),'cart_remove_coupon' => route('admin.order.cart_remove_coupon'),'cart_clear' => route('admin.order.cart_clear'),'product_discount' => route('admin.order.product_discount')]) }}"></div>
<script src="{{ asset('admin/assets/js/admin-page-order-create.js') }}"></script>
@endpush
