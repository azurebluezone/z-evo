@extends('backEnd.layouts.app')
@section('title','Permissions Create')

@section('content')

<x-admin.page-header title="Permissions Create">
    <x-admin.button variant="outline-secondary" shape="square" ripple="true" href="{{ route('permissions.index') }}">
        <i class="ri ri-arrow-left-line me-1"></i> Manage
    </x-admin.button>
    <x-admin.button variant="primary" shape="square" ripple="true" type="submit" form="permissionsForm">
        <i class="ri ri-save-line me-1"></i> Submit
    </x-admin.button>
</x-admin.page-header>

<div class="app-ecommerce">
<div class="row">
    <div class="col-12">

        <div class="card">
            <div class="card-body">
                <form action="{{ route('permissions.store') }}" method="POST" class="row g-3" data-parsley-validate="" enctype="multipart/form-data" id="permissionsForm">
                    @csrf
                    <div class="col-sm-12">
                        <div class="mb-3">
                            <label for="name" class="form-label">Name *</label>
                            <input type="text" class="form-control @error('name') is-invalid @enderror" name="name" value="{{ old('name') }}" id="name" required="">
                            @error('name')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>
                    </div>
                    <div class="col-12">
                        <x-admin.button variant="success" type="submit">Submit</x-admin.button>
                    </div>
                </form>
            </div> <!-- end card-body-->
        </div> <!-- end card-->
    </div>
</div>

</div>
@endsection
