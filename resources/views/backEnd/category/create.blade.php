@extends('backEnd.layouts.app')
@section('title','Category Create')
@section('content')


<div class="row">
  <div class="col-12">

    <div class="app-ecommerce">
      <div class="card rounded-0">
        <div class="card-body">
          <form action="{{ route('categories.store') }}" method="POST" class="row g-4" data-parsley-validate="" enctype="multipart/form-data" id="categoryForm">
            @csrf

            <div class="col-12 col-md-6">
                <x-admin.input name="name" label="Name" placeholder="Enter Category Name" required />
            </div>

            <div class="col-12 col-md-6">
                <x-admin.media-picker name="image_media" label="Category Image"
                    :value="old('image_media')" />
            </div>

            <div class="col-12">
                @component('backEnd.layouts.partials.collapse-card', ['title' => 'SEO Meta Tags', 'collapseId' => 'seoMetaCollapse', 'toggleText' => 'SEO'])
                    @php
                        $model = new App\Models\Category();
                    @endphp
                    @include('backEnd.layouts.partials.seo-meta-form')
                @endcomponent
            </div>

            <div class="col-12 col-md-6">
                <x-admin.switch name="status" label="Active" :checked="true" />
            </div>

            <div class="col-12 col-md-6">
                <x-admin.switch name="front_view" label="Front View (Visible)" :checked="(bool) old('front_view')" />
            </div>

                  <div class="d-flex justify-content-end gap-2 mb-4">
          <x-admin.button variant="primary" shape="square" ripple="true" type="submit" form="categoryForm">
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
