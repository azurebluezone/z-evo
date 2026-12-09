@extends('backEnd.layouts.app')
@section('title','Subcategory Edit')
@section('content')

<div class="row">
  <div class="col-12">

<div class="app-ecommerce">
<div class="row">
    <div class="col-12">
        <div class="card rounded-0">
            <div class="card-body">
                <form action="{{ route('subcategories.update') }}" method="POST" class="row g-4" data-parsley-validate="" enctype="multipart/form-data" id="subcategoriesForm">
                    @csrf
                    <input type="hidden" value="{{ $edit_data->id }}" name="id">

                    <div class="col-12">
                        <x-admin.select name="category_id" label="Category"
                                        :options="($categories ?? collect())->pluck('name', 'id')->all()"
                                        :selected="$edit_data->category_id ?? null"
                                        placeholder="Select Category.." required />
                    </div>

                    <div class="col-12">
                        <x-admin.input name="subcategoryName" label="Subcategory Name" :value="$edit_data->subcategoryName ?? ''" placeholder="Enter Subcategory Name" required />
                    </div>

                    <div class="col-12 col-md-6">
                        <x-admin.input name="image" label="Subcategory Image" type="file" class="js-dropify" accept="image/*" />
                        <div class="mt-2">
                            <x-admin.media-picker name="image_media" label="Or pick from media library" :value="old('image_media')" />
                        </div>
                        @if(!empty($edit_data->image))
                            <div class="form-text">Current: {{ $edit_data->image }}</div>
                        @endif
                    </div>

                    <div class="col-12">
                      <div class="card rounded-0 border mb-0">
                        <div class="card-header border-bottom">
                            <h6 class="mb-0 fw-semibold">SEO Settings</h6>
                        </div>
                        <div class="card-body">
                            @php
                                $model = $edit_data;
                            @endphp
                                        @component('backEnd.layouts.partials.collapse-card', ['title' => 'SEO Meta Tags', 'collapseId' => 'seoMetaCollapse', 'toggleText' => 'SEO'])
                @include('backEnd.layouts.partials.seo-meta-form')
            @endcomponent
                        </div>
                      </div>
                    </div>

                    <div class="col-12 col-md-6">
                        <x-admin.switch name="status" label="Active" :checked="((int) ($edit_data->status ?? 0) === 1)" />
                    </div>

                    <div class="col-12">
                    </div>
                        <div class="d-flex justify-content-end gap-2 mb-4">
          <x-admin.button variant="primary" shape="square" ripple="true" type="submit" form="subcategoriesForm">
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
