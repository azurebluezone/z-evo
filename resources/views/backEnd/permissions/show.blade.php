@extends('backEnd.layouts.app')
@section('title','Roles Show')
@section('content')
<div class="container-fluid">

    <div class="card rounded-0 mb-4">
        <div class="card-header header-elements" data-admin-header>
            <div>
                <h5 class="mb-0">Permissions Show</h5>
            </div>
            <div class="card-header-elements ms-auto">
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
