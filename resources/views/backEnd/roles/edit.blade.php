@extends('backEnd.layouts.app')
@section('title','Roles Edit')
@section('content')

<div class="row">
  <div class="col-12">

<div class="app-ecommerce">
<div class="container-fluid">

   <div class="row">
    <div class="col-lg-12">
        <div class="card">
            <div class="card-body">
                <form action="{{route('roles.update')}}" method="POST" class="row g-4" data-parsley-validate=""  enctype="multipart/form-data" id="rolesForm">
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
                      <div class="col-sm-12">
                          <div class="form-check checkall text-primary">
                            <input type="checkbox" class="form-check-input">
                            <label class="form-check-label" for="checkall">Check All</label>
                        </div>
                        <div class="row">
                        @foreach($permission as $value)
                        <div class="col-sm-4 my-1">
                            <div class="form-check">
                                <input type="checkbox" name="permission[]" class="form-check-input" value="{{$value->id}}" id="customCheck{{$value->id}}"  @foreach($edit_data->permissions as $permission) {{$permission->id==$value->id?'checked':''}} @endforeach >
                                <label class="form-check-label" for="customCheck{{$value->id}}">{{$value->name}}</label>
                            </div>
                        </div>
                        @endforeach
                        </div>
                      </div>
                    <div class="mt-3">
                        <x-admin.button variant="success" type="submit">Submit</x-admin.button>
                    </div>

                        <div class="d-flex justify-content-end gap-2 mb-4">
          <x-admin.button variant="primary" shape="square" ripple="true" type="submit" form="rolesForm">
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
