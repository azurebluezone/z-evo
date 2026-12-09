@extends('backEnd.layouts.app')
@section('title','Brand Create')
@section('content')

<div class="row">
  <div class="col-12">

<div class="app-ecommerce">
<div class="row">
    <div class="col-12">
        <div class="card rounded-0">
            <div class="card-body">
                <form action="{{ route('brands.store') }}" method="POST" class="row g-4" data-parsley-validate="" enctype="multipart/form-data" id="brandsForm">
                    @csrf

                    <div class="col-12">
                        <x-admin.input name="name" label="Brand Name" :value="old('name')" placeholder="Enter Brand Name" required />
                    </div>

                    <div class="col-12">
                        <x-admin.media-picker name="image_media" label="Brand Image" />
                    </div>

                    <div class="col-12">
                      <div class="card rounded-0 border mb-0">
                        <div class="card-header border-bottom">
                            <h6 class="mb-0 fw-semibold">SEO Settings</h6>
                        </div>
                        <div class="card-body">
                            @php
                                $model = new App\Models\Brand();
                            @endphp
                                        @component('backEnd.layouts.partials.collapse-card', ['title' => 'SEO Meta Tags', 'collapseId' => 'seoMetaCollapse', 'toggleText' => 'SEO'])
                @include('backEnd.layouts.partials.seo-meta-form')
            @endcomponent
                        </div>
                      </div>
                    </div>

                    <div class="col-12 col-md-6">
                        <x-admin.switch name="status" label="Active" :checked="true" />
                    </div>
                        <div class="d-flex justify-content-end gap-2 mb-4">
          <x-admin.button variant="primary" shape="square" ripple="true" type="submit" form="brandsForm">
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
