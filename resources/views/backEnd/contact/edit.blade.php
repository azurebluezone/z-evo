@extends('backEnd.layouts.app')
@section('title','Contact Edit')
@section('content')

<div class="row">
  <div class="col-12">
    <div class="card rounded-0 mb-4">
      <div class="card-header header-elements" data-admin-header>
        <h5 class="mb-0 me-2">Contact Information</h5>
        <div class="card-header-elements ms-auto">
          <x-admin.button variant="outline-secondary" shape="square" ripple="true" href="{{ route('contact.index') }}">
            <i class="ri ri-list-check me-1"></i> Manage Contacts
          </x-admin.button>
        </div>
      </div>
      <div class="card-body">
        <form action="{{ route('contact.update') }}" method="POST" class="row g-4" enctype="multipart/form-data" id="contactForm">
          @csrf
          <input type="hidden" name="hidden_id" value="{{ $edit_data->id }}">
          <input type="hidden" name="status" value="0">

          <div class="col-12 col-md-6">
            <x-admin.input name="hotline" id="hotline" label="Hotline Number" :value="$edit_data->hotline" />
          </div>

          <div class="col-12 col-md-6">
            <x-admin.input name="hotmail" id="hotmail" label="Hot Mail" type="email" :value="$edit_data->hotmail" />
          </div>

          <div class="col-12 col-md-6">
            <x-admin.input name="phone" id="phone" label="Phone Number" :value="$edit_data->phone" required />
          </div>

          <div class="col-12 col-md-6">
            <x-admin.input name="email" id="email" label="Email Address" type="email" :value="$edit_data->email" />
          </div>

          <div class="col-12 col-md-6">
            <x-admin.input name="address" id="address" label="Address" :value="$edit_data->address" required />
          </div>

          <div class="col-12 col-md-6">
            <x-admin.input name="maplink" id="maplink" label="Google Map" :value="$edit_data->maplink" />
          </div>

          <div class="col-12 col-md-6">
            <label class="form-label d-block fw-semibold">Status</label>
            <div class="form-check form-switch custom-switch-sharp">
              <input type="checkbox" class="form-check-input rounded-0" value="1" name="status" @if($edit_data->status == 1) checked @endif>
              <label class="form-check-label">Active</label>
            </div>
          </div>

          <div class="col-12">
            <div class="d-flex justify-content-end gap-2">
              <x-admin.button variant="primary" shape="square" ripple="true" type="submit" form="contactForm">
                <i class="ri ri-save-line me-1"></i> Update Contact
              </x-admin.button>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

@endsection
