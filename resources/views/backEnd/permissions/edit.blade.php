@extends('backEnd.layouts.app')
@section('title','Permissions Edit')

@section('content')

<div class="row">
  <div class="col-12">

<div class="app-ecommerce">
<div class="container-fluid">

   <div class="row">
    <div class="col-lg-12">
        <div class="card">
            <div class="card-body">
                <form action="{{route('permissions.update')}}" method="POST" class="row g-4" data-parsley-validate=""  enctype="multipart/form-data" id="permissionsForm">
                    @csrf
                    <input type="hidden" name="hidden_id" value="{{$edit_data->id}}">
                    <div class="col-sm-12">
                        <div class="form-group mb-3">
                            <label for="name" class="form-label">Name *</label>
                            <input type="text" class="form-control @error('name') is-invalid @enderror" name="name" value="{{ $edit_data->name}}" id="name" required="">
                            @error('name')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>
                    </div>
                    <!-- col-end -->
                    <div class="mt-3">
                        <x-admin.button variant="success" type="submit">Submit</x-admin.button>
                    </div>

                        <div class="d-flex justify-content-end gap-2 mb-4">
          <x-admin.button variant="primary" shape="square" ripple="true" type="submit" form="permissionsForm">
            <i class="ri ri-save-line me-1"></i> Save
          </x-admin.button>
        </div>
      </form>

            </div> <!-- end card-body-->
        </div> <!-- end card-->
    </div> <!-- end col-->
   </div>
</div>

    </div>
  </div>
</div>
@endsection
