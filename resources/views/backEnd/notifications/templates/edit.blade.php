@extends('backEnd.layouts.app')
@push('css')
<link rel="stylesheet" href="{{ asset('admin/assets/css/admin-page-notification-templates.css') }}">
@endpush
@section('title','Edit Notification Template')

@section('content')

<div class="row">
  <div class="col-12">

<div class="app-ecommerce">
<div class="w-100">
  <div class="row">
    <div class="col-12">
      <div class="card">
        <div class="card-body">
          <form method="post" action="{{ route('admin.notification-templates.update', $template->id) }}" id="edit-notification-templateForm">
            @csrf

            @include('backEnd.notifications.templates._form', ['template' => $template])

            <x-admin.button variant="primary" type="submit">Update</x-admin.button>
                  <div class="d-flex justify-content-end gap-2 mb-4">
          <x-admin.button variant="primary" shape="square" ripple="true" type="submit" form="edit-notification-templateForm">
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
</div>
@endsection
