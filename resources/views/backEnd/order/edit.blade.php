@extends('backEnd.layouts.app')
@section('title','Edit Order')

@section('content')
<div class="row">
    <div class="col-12">

        {{-- Page header: one title, actions on the right. --}}
        <div class="card rounded-0 mb-4">
            <div class="card-header d-flex justify-content-between align-items-center bg-white border-bottom py-3">
                <h5 class="mb-0 text-uppercase fw-bold">Edit Order #{{ $order->invoice_id }}</h5>
                <div class="d-flex align-items-center gap-2">
                    <x-admin.button variant="outline-secondary" shape="square" ripple="true" href="{{ url('/admin/order/all') }}">
                        <i class="ri ri-arrow-left-line me-1"></i> Manage
                    </x-admin.button>
                    <form method="get" action="{{ route('admin.order.cart_clear') }}" class="d-inline" id="cartClearForm">
                        @csrf
                        <x-admin.button variant="outline-danger" shape="square" type="submit" class="delete-confirm" title="Clear the cart">
                            <i class="ri ri-delete-bin-line me-1"></i> Cart Clear
                        </x-admin.button>
                    </form>
                    <x-admin.button variant="primary" shape="square" ripple="true" type="submit" form="orderForm">
                        <i class="ri ri-save-line me-1"></i> Update
                    </x-admin.button>
                </div>
            </div>
        </div>

        <div class="app-ecommerce">
            <form action="{{ route('admin.order.update') }}" method="POST" class="pos_form" enctype="multipart/form-data" id="orderForm">
                @csrf
                <input type="hidden" value="{{ $order->id }}" name="order_id">

                {{-- 1. ORDER INFORMATION -------------------------------------- --}}
                <div class="card rounded-0 mb-4">
                    <div class="card-header border-bottom">
                        <h5 class="card-title mb-0 fw-semibold">Order Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="row g-4">
                            <div class="col-12 col-md-6">
                                <div class="form-floating form-floating-outline">
                                    <select id="cart_add" class="form-select rounded-0">
                                        <option value="">Search to add</option>
                                        @foreach($products as $value)
                                            <option value="{{ $value->id }}">{{ $value->name }}</option>
                                        @endforeach
                                    </select>
                                    <label for="cart_add">Add Products</label>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="table-responsive">
                                    <table class="table table-hover align-middle mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width:10%">Image</th>
                                                <th style="width:30%">Name</th>
                                                <th style="width:15%">Qty</th>
                                                <th style="width:15%">Price</th>
                                                <th style="width:15%">Total</th>
                                                <th style="width:15%">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody id="cartTable">
                                            @php $product_discount = 0; @endphp
                                            @foreach($cartinfo as $key => $value)
                                                <tr>
                                                    @php
                                                        $imgPath = preg_replace('~^public/~', '', (string) ($value->options->image ?? ''));
                                                        $imgPath = ltrim($imgPath, '/');
                                                        $fallbackImg = \App\Support\MediaPath::fallbackPath();
                                                        $imgSrc = $imgPath ? asset($imgPath) : asset($fallbackImg);
                                                    @endphp
                                                    <td><img height="40" src="{{ $imgSrc }}" class="rounded" alt="{{ $value->name }}" onerror="this.src='{{ asset($fallbackImg) }}'"></td>
                                                    <td>
                                                        <a href="{{ route('product', $value->options->slug ?? '') }}" target="_blank" class="fw-medium">
                                                            {{ $value->name }}
                                                        </a>
                                                    </td>
                                                    <td>
                                                        <div class="d-flex align-items-center">
                                                            <x-admin.button variant="outline-secondary" size="sm" class="px-2 cart_decrement" value="{{ $value->qty }}" data-id="{{ $value->rowId }}">-</x-admin.button>
                                                            <input type="text" class="form-control form-control-sm text-center mx-1" value="{{ $value->qty }}" style="width: 40px;" readonly />
                                                            <x-admin.button variant="outline-secondary" size="sm" class="px-2 cart_increment" value="{{ $value->qty }}" data-id="{{ $value->rowId }}">+</x-admin.button>
                                                        </div>
                                                    </td>
                                                    <td>৳{{ $value->price }}</td>
                                                    <td>৳{{ ($value->price - ($value->options->product_discount ?? 0)) * $value->qty }}</td>
                                                    <td>
                                                        <x-admin.button variant="text-danger" size="sm" shape="icon" class="cart_remove" type="button" data-id="{{ $value->rowId }}" aria-label="Remove">
                                                            <i class="ri ri-delete-bin-line"></i>
                                                        </x-admin.button>
                                                    </td>
                                                </tr>
                                                @php
                                                    $product_discount += ($value->options->product_discount ?? 0) * $value->qty;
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

                {{-- 2. CUSTOMER INFORMATION ----------------------------------- --}}
                <div class="card rounded-0 mb-4">
                    <div class="card-header border-bottom">
                        <h5 class="card-title mb-0 fw-semibold">Customer Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="row g-4">
                            <div class="col-12 col-md-6">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control rounded-0" name="name" id="customerName" placeholder="Customer name" value="{{ $shippinginfo->name ?? '' }}">
                                    <label for="customerName">Customer Name</label>
                                </div>
                            </div>
                            <div class="col-12 col-md-6">
                                <div class="form-floating form-floating-outline">
                                    <input type="tel" class="form-control rounded-0" name="phone" id="customerPhone" placeholder="Phone number" value="{{ $shippinginfo->phone ?? '' }}">
                                    <label for="customerPhone">Phone Number</label>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="form-floating form-floating-outline">
                                    <textarea class="form-control rounded-0" name="address" id="shippingAddress" placeholder="Shipping address" style="height: 100px">{{ $shippinginfo->address ?? '' }}</textarea>
                                    <label for="shippingAddress">Shipping Address</label>
                                </div>
                            </div>
                            <div class="col-12 col-md-6">
                                <div class="form-floating form-floating-outline">
                                    <select id="area" class="form-select rounded-0" name="area">
                                        <option value="">Delivery Area</option>
                                        @foreach($shippingcharge as $key => $value)
                                            <option value="{{ $value->id }}" @if(isset($shippinginfo->area) && $shippinginfo->area == $value->name) selected @endif>{{ $value->name }}</option>
                                        @endforeach
                                    </select>
                                    <label for="area">Delivery Area</label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- 3. PAYMENT & SUMMARY -------------------------------------- --}}
                <div class="card rounded-0 mb-4">
                    <div class="card-header border-bottom">
                        <h5 class="card-title mb-0 fw-semibold">Payment & Summary</h5>
                    </div>
                    <div class="card-body">
                        <div class="row g-4">
                            <div class="col-12 col-lg-6">
                                <div class="table-responsive">
                                    <table class="table table-hover align-middle mb-0">
                                        <tbody id="cart_details">
                                            @php
                                                $subtotal = Cart::instance('pos_shopping')->subtotal();
                                                $subtotal = str_replace(',', '', $subtotal);
                                                $subtotal = str_replace('.00', '', $subtotal);
                                                $shipping = Session::get('pos_shipping') ?? 0;
                                                $total_discount = (Session::get('pos_manual_discount') ?? 0) + (Session::get('pos_coupon_discount') ?? 0) + (Session::get('product_discount') ?? 0);
                                            @endphp
                                            <tr>
                                                <td>Sub Total</td>
                                                <td class="text-end fw-medium">৳{{ $subtotal }}</td>
                                            </tr>
                                            <tr>
                                                <td>Shipping Fee</td>
                                                <td class="text-end fw-medium">৳{{ $shipping }}</td>
                                            </tr>
                                            <tr>
                                                <td class="text-danger">Discount</td>
                                                <td class="text-end fw-medium text-danger">৳{{ $total_discount }}</td>
                                            </tr>
                                            <tr class="border-top">
                                                <td class="pt-2"><strong>Total</strong></td>
                                                <td class="text-end pt-2"><strong>৳{{ ($subtotal + $shipping) - $total_discount }}</strong></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <div class="col-12 col-lg-6">
                                <div class="form-floating form-floating-outline mb-3">
                                    <select name="order_status" id="orderStatus" class="form-select rounded-0">
                                        <option value="">Select status</option>
                                        @foreach($orderstatus as $st)
                                            <option value="{{ $st->id }}" @if(isset($order) && (int) $order->order_status === (int) $st->id) selected @endif>{{ $st->name }}</option>
                                        @endforeach
                                    </select>
                                    <label for="orderStatus">Order Status</label>
                                </div>

                                <div class="form-floating form-floating-outline mb-3">
                                    <input type="number" min="0" step="0.01" class="form-control rounded-0" id="pos_manual_discount" value="{{ Session::get('pos_manual_discount') ?? '' }}" placeholder="0.00">
                                    <label for="pos_manual_discount">Manual Discount</label>
                                </div>

                                <label for="pos_coupon_code" class="form-label fw-semibold">Coupon Code</label>
                                <div class="input-group mb-1">
                                    <input type="text" class="form-control rounded-0" id="pos_coupon_code" value="{{ Session::get('pos_coupon_code') ?? '' }}" placeholder="Enter coupon">
                                    <x-admin.button variant="outline-primary" type="button" id="pos_apply_coupon">Apply</x-admin.button>
                                    <x-admin.button variant="outline-danger" type="button" id="pos_remove_coupon">Remove</x-admin.button>
                                </div>
                                <small class="text-muted d-block mb-3" id="pos_coupon_msg"></small>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- 4. PAYMENT COMPLETION -------------------------------------
                     The card sits inside #orderForm for visual order only. Its
                     controls point at #orderPaymentForm with the HTML5 form
                     attribute, so they post to the payment endpoint and are
                     never submitted by the order Save button. --}}
                @include('backEnd.order._payment_form', ['order' => $order, 'paymentMethods' => $paymentMethods ?? [], 'embedded' => true])

                {{-- 5. ADMIN NOTE (below payment, above courier) --------------- --}}
                <div class="card rounded-0 mb-4" id="adminNoteCard">
                    <div class="card-header border-bottom">
                        <h5 class="card-title mb-0 fw-semibold">Admin Note</h5>
                    </div>
                    <div class="card-body">
                        <div class="form-floating form-floating-outline">
                            <textarea class="form-control rounded-0" name="admin_note" id="adminNote" placeholder="Internal note about this order" style="height: 100px">{{ old('admin_note', $order->admin_note) }}</textarea>
                            <label for="adminNote">Admin Note</label>
                        </div>
                    </div>
                </div>

                {{-- Save actions ------------------------------------------------ --}}
                <div class="card rounded-0 mb-4">
                    <div class="card-header border-bottom">
                        <h5 class="card-title mb-0 fw-semibold">Save Actions</h5>
                    </div>
                    <div class="card-body">
                        <div class="d-flex flex-wrap justify-content-end gap-2">
                            <x-admin.button variant="primary" shape="square" ripple="true" type="submit">
                                <i class="ri ri-save-line me-1"></i> Save Order Changes
                            </x-admin.button>
                        </div>
                    </div>
                </div>
            </form>

            {{-- The payment controls rendered above belong to this form. It is
                 empty on purpose: a nested <form> inside #orderForm would be
                 invalid HTML, and the payment card must stay between the order
                 details and the admin note. --}}
            <form id="orderPaymentForm" method="POST" action="{{ route('admin.order.payment.update', ['invoice_id' => $order->invoice_id]) }}">
                @csrf
            </form>

            {{-- 6. COURIER (last step) ---------------------------------------
                 Sending a parcel is billable and irreversible, so it stays a
                 separate, final action instead of sitting next to Save. --}}
            <div class="card rounded-0 mb-4" id="courierCard">
                <div class="card-header border-bottom">
                    <h5 class="card-title mb-0 fw-semibold">Courier</h5>
                </div>
                <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <p class="text-muted small mb-0">
                        The district is taken from the delivery address saved on this order; the courier gets that address and the parcel details on the preview screen.
                    </p>
                    <x-admin.button variant="outline-primary" shape="square" href="{{ route('admin.order.courier.choose', ['order' => $order->id ?? request('invoice_id')]) }}">
                        <i class="ri ri-truck-line me-1"></i> Send to courier
                    </x-admin.button>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('script')
<div class="d-none" data-cart-urls="{{ json_encode(['cart_content' => route('admin.order.cart_content'),'cart_details' => route('admin.order.cart_details'),'cart_increment' => route('admin.order.cart_increment'),'cart_decrement' => route('admin.order.cart_decrement'),'cart_remove' => route('admin.order.cart_remove'),'cart_shipping' => route('admin.order.cart_shipping'),'cart_add' => route('admin.order.cart_add'),'cart_extra_discount' => route('admin.order.cart_extra_discount'),'cart_apply_coupon' => route('admin.order.cart_apply_coupon'),'cart_remove_coupon' => route('admin.order.cart_remove_coupon')]) }}"></div>
<script src="{{ asset('admin/assets/js/admin-page-order-edit.js') }}"></script>
@endpush
