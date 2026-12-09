@extends('backEnd.layouts.app')
@section('title','Category Edit')
@section('content')


<div class="row">
  <div class="col-12">

<div class="app-ecommerce">
<div class="card rounded-0">
    <div class="card-body">
        <form action="{{ route('categories.update') }}" method="POST" class="row g-4" data-parsley-validate="" enctype="multipart/form-data" id="categoriesForm">
            @csrf
            <input type="hidden" value="{{ $edit_data->id ?? '' }}" name="id">

            <div class="col-12 col-md-6">
                <x-admin.input name="name" label="Name" :value="$edit_data->name ?? ''" placeholder="Enter Category Name" required />
            </div>

            <div class="col-12 col-md-6">
                <x-admin.media-picker name="image_media" label="Category Image"
                    :value="\App\Models\MediaItem::idForPath($edit_data->image ?? null)" />
            </div>

            <div class="col-12">
                @include('frontend.layouts.partials.seo-fields', ['edit_data' => $edit_data])
            </div>

            <div class="col-12 col-md-6">
                <x-admin.switch name="status" label="Active" :checked="((old('status', $edit_data->status ?? 0) == 1))" />
            </div>

            <div class="col-12 col-md-6">
                <x-admin.switch name="front_view" label="Front View (Visible)" :checked="((old('front_view', $edit_data->front_view ?? 0) == 1))" />
            </div>

            <div class="col-12 text-end border-top pt-3">
                <x-admin.button variant="success" shape="square" class="px-5" type="submit">
                    <i class="ri ri-refresh-line me-1"></i> Update Category
                </x-admin.button>
            </div>
                <div class="d-flex justify-content-end gap-2 mb-4">
          <x-admin.button variant="primary" shape="square" ripple="true" type="submit" form="categoriesForm">
            <i class="ri ri-save-line me-1"></i> Save
          </x-admin.button>
        </div>
      </form>
    </div>
</div>

    </div>
  </div>
</div>
@endsection
