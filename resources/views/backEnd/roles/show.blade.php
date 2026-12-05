@extends('backEnd.layouts.app')
@section('title','Roles Show')
@section('content')
<div class="container-fluid">

    <div class="card rounded-0 mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 bg-white border-bottom py-3">
            <div>
                <h5 class="mb-0 text-uppercase fw-bold">Roles Show</h5>
                <div class="text-muted small mt-1" data-admin-subtitle>What this role can do, grouped by permission.</div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
<a href="{{route('users.index')}}" class="btn btn-outline-secondary btn-square">Manage</a>
            </div>
        </div>
    </div>
   <div class="row">
    <div class="col-lg-12">
        <div class="card">
            <div class="card-body">
                <div class="row">
                    <div class="col-xs-12 col-sm-12 col-md-12">
                        <div class="form-group">
                            <h5><strong>Name:</strong>
                            {{ $role->name }}</h5>
                        </div>
                    </div>
                    <div class="col-xs-12 col-sm-12 col-md-12">
                        <div class="form-group">
                            <strong>Permissions:</strong>
                            @if(!empty($rolePermissions))
                                @foreach($rolePermissions as $v)
                                    <x-admin.button variant="outline-secondary" size="sm" shape="square">{{ $v->name }}</x-admin.button>
                                @endforeach
                            @endif
                        </div>
                    </div>
                </div>
            </div> <!-- end card-body-->
        </div> <!-- end card-->
    </div> <!-- end col-->
   </div>
</div>
@endsection
