@extends('backEnd.layouts.app')
@section('title','Permissions Manage')

@section('content')
<div class="card rounded-0">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-white border-bottom py-3">
        <h5 class="mb-0 text-uppercase fw-bold">Manage Permissions</h5>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <x-admin.button variant="primary" shape="square" ripple="true" href="{{route('permissions.create')}}">
                <i class="icon-base ri ri-add-line me-1"></i> Create
            </x-admin.button>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="card-datatable table-responsive">
            <table class="table table-hover align-middle mb-0 w-100">
                <thead class="table-light">
                    <tr>
                        <th style="width:8%">SL</th>
                        <th>Name</th>
                        <th style="width:18%" class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($show_data as $key=>$value)
                    <tr>
                        <td>{{$loop->iteration}}</td>
                        <td class="fw-medium">{{$value->name}}</td>
                        <td class="text-end">
                            <div class="d-inline-flex justify-content-end align-items-center gap-1">
                                <x-admin.button variant="text-secondary" size="sm" shape="icon square" ripple="true" href="{{route('permissions.edit',$value->id)}}" title="Edit" data-bs-toggle="tooltip" data-bs-title="Edit">
                                    <i class="icon-base ri ri-edit-box-line icon-22px"></i>
                                </x-admin.button>

                                <form method="post" action="{{route('permissions.destroy')}}" class="d-inline">
                                    @csrf
                                    <input type="hidden" value="{{$value->id}}" name="hidden_id">
                                    <x-admin.button variant="text-danger" size="sm" shape="icon square" ripple="true" class="delete-confirm" type="submit" title="Delete" data-bs-toggle="tooltip" data-bs-title="Delete">
                                        <i class="icon-base ri ri-delete-bin-7-line icon-22px"></i>
                                    </x-admin.button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
