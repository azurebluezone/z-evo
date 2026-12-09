@extends('backEnd.layouts.app')
@section('title','Page Create')
@section('content')

<div class="row">
  <div class="col-12">
    <div class="card rounded-0 mb-4">
      <div class="card-header header-elements" data-admin-header>
        <h5 class="mb-0 me-2">Page Create</h5>
        <div class="card-header-elements ms-auto">
          <x-admin.button variant="outline-secondary" shape="square" ripple="true" href="{{ route('pages.index') }}">
            <i class="ri ri-list-check me-1"></i> Manage Pages
          </x-admin.button>
        </div>
      </div>
    </div>

    <div class="app-ecommerce">
      <div class="card rounded-0">
        <div class="card-body">
          <form action="{{ route('pages.store') }}" method="POST" class="row g-4" data-parsley-validate="" enctype="multipart/form-data" id="pagesForm">
            @csrf

            <div class="col-12 col-md-6">
              <x-admin.input name="name" label="Name" :value="old('name')" required />
            </div>

            <div class="col-12 col-md-6">
              <x-admin.input name="title" label="Title" :value="old('title')" required />
            </div>

            <div class="col-12">
              <label for="description" class="form-label">Description<span class="text-danger ms-1" aria-hidden="true">*</span></label>
              <textarea class="form-control d-none @error('description') is-invalid @enderror" name="description" rows="6" id="description" required="">{{ old('description') }}</textarea>
              <div
                  id="description-editor"
                  class="js-quill-editor"
                  data-quill-theme="snow"
                  data-quill-toolbar-preset="full"
                  data-quill-target="#description"
                  data-quill-placeholder="Write page description..."
                  data-quill-initial-html="{{ e((string) old('description')) }}"
                  style="min-height: 260px;"></div>
              @error('description')
                <div class="invalid-feedback d-block">{{ $message }}</div>
              @enderror
            </div>

            <div class="col-12">
              @php
                  $model = new App\Models\CreatePage();
              @endphp
              @component('backEnd.layouts.partials.collapse-card', ['title' => 'SEO Meta Tags', 'collapseId' => 'seoMetaCollapse', 'toggleText' => 'SEO'])
                  @include('backEnd.layouts.partials.seo-meta-form')
              @endcomponent
            </div>

            <div class="col-12 col-md-6">
              <x-admin.switch name="status" label="Active" :checked="true" />
            </div>

            <div class="col-12">
              <div class="d-flex justify-content-end gap-2">
                <x-admin.button variant="primary" shape="square" ripple="true" type="submit">
                  <i class="ri ri-save-line me-1"></i> Save Page
                </x-admin.button>
              </div>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>

@endsection
