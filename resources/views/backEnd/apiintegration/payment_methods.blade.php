@extends('backEnd.layouts.app')
@section('title','Payment Methods')

@section('content')
<div class="card rounded-0">
  <div class="card-header header-elements" data-admin-header>
    <h5 class="mb-0">Payment Methods</h5>
    <div class="card-header-elements ms-auto">
      <x-admin.button variant="outline-secondary" shape="square" ripple="true" href="{{ route('paymentgeteway.manage') }}">Settings</x-admin.button>
      <x-admin.button variant="primary" shape="square" ripple="true" type="submit" form="paymentMethodsForm">Submit</x-admin.button>
    </div>
  </div>

  <div class="card-body p-0">
    <form id="paymentMethodsForm" method="POST" action="{{ route('paymentgeteway.methods.update') }}">
      @csrf
      <div class="card-datatable table-responsive">
        <table class="table table-hover align-middle mb-0 w-100">
          <thead class="table-light">
            <tr>
              <th>Method</th>
              <th>Provider</th>
              <th class="text-end">Status</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td class="fw-medium">Cash On Delivery</td>
              <td class="text-muted">Built in</td>
              <td class="text-end">
                <div class="d-inline-flex justify-content-end">
                  <x-admin.switch name="cod" label="Enabled" :checked="(bool) $codEnabled" />
                </div>
              </td>
            </tr>
            <tr>
              <td class="fw-medium">Bkash</td>
              <td class="text-muted">PaymentGateway</td>
              <td class="text-end">
                <div class="d-inline-flex justify-content-end">
                  <x-admin.switch name="bkash" label="Enabled" :checked="$bkash->status == 1" />
                </div>
              </td>
            </tr>
            <tr>
              <td class="fw-medium">Shurjopay</td>
              <td class="text-muted">PaymentGateway</td>
              <td class="text-end">
                <div class="d-inline-flex justify-content-end">
                  <x-admin.switch name="shurjopay" label="Enabled" :checked="$shurjopay->status == 1" />
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </form>
  </div>
</div>
@endsection
