@extends('backEnd.layouts.app')
@section('title','Shipping Charge Create')

@section('content')

<div class="row">
  <div class="col-12">

<div class="app-ecommerce">
<div class="row">
    <div class="col-lg-12">
        <div class="card mb-6">
            <div class="card-body">
                <form action="{{route('shippingcharges.store')}}" method="POST" class="row g-4" id="shippingchargesForm">
                    @csrf

                    <div class="col-sm-6">
                        <div class="form-floating form-floating-outline">
                            <input type="text" class="form-control @error('name') is-invalid @enderror" name="name" value="{{ old('name') }}" id="areaName" placeholder="Area name">
                            <label for="areaName">Area Name</label>
                            @error('name')
                            <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                            @enderror
                        </div>
                    </div>

                    <div class="col-sm-6">
                        <div class="form-floating form-floating-outline">
                            <input type="text" class="form-control @error('amount') is-invalid @enderror" name="amount" value="{{ old('amount') }}" id="chargeAmount" placeholder="Amount">
                            <label for="chargeAmount">Charge Amount</label>
                            @error('amount')
                            <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                            @enderror
                        </div>
                    </div>

                    <div class="col-sm-6">
                        <label class="form-label d-block">Status</label>
                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" role="switch" id="statusSwitch" value="1" name="status" checked>
                            <label class="form-check-label" for="statusSwitch">Active</label>
                        </div>
                        @error('status')
                        <span class="invalid-feedback d-block" role="alert"><strong>{{ $message }}</strong></span>
                        @enderror
                    </div>

                    <div class="col-12 text-end">
                        <x-admin.button variant="primary" ripple="true" class="waves-light" type="submit">
                            <i class="icon-base ri ri-save-line me-2"></i>Create Shipping Charge
                        </x-admin.button>
                    </div>
                        <div class="d-flex justify-content-end gap-2 mb-4">
          <x-admin.button variant="primary" shape="square" ripple="true" type="submit" form="shippingchargesForm">
            <i class="ri ri-save-line me-1"></i> Save
          </x-admin.button>
        </div>
      </form>
            </div>
        </div>
    </div>
</div>

    </div>
  </div>
</div>
@endsection
