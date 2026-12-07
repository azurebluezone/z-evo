@extends('backEnd.layouts.app')

@section('title','Product Create')

@push('css')
<link rel="stylesheet" href="{{ asset('admin/assets/css/admin-page-product-create.css') }}">
@endpush

@section('content')
  <div class="row">
    <div class="col-12">
      <div class="card rounded-0 mb-4">
        <div class="card-header d-flex justify-content-between align-items-center bg-white border-bottom py-3">
          <h5 class="mb-0 text-uppercase fw-bold">Create Product</h5>
          <div class="d-flex align-items-center gap-2">
            <x-admin.button variant="outline-secondary" shape="square" ripple="true" href="{{ route('products.index') }}">
                <i class="ri ri-arrow-left-line me-1"></i> All Products
            </x-admin.button>
          </div>
        </div>
      </div>


      <div class="app-ecommerce">
        <form action="{{route('products.store')}}" method="POST" class="row" enctype="multipart/form-data" id="productForm">
        @csrf

        <div class="col-12">
          <div class="card rounded-0 mb-4">
            <div class="card-header border-bottom">
              <h5 class="card-title mb-0 fw-semibold">Product Information</h5>
            </div>
            <div class="card-body">

              <div class="row g-4">
                <div class="col-12 col-sm-6">
                  <x-admin.input name="name" id="name" label="Product Name" :value="old('name')" required />
                </div>

                <div class="col-12 col-sm-6">
                  <label for="category_id" class="form-label fw-semibold">Categories *</label>
                  <select class="form-select rounded-0 @error('category_id') is-invalid @enderror" name="category_id" id="category_id">
                    <option value="">Select Category..</option>
                    @if(isset($categories) && count($categories) > 0)
                        @foreach($categories as $category)
                        <option value="{{$category->id ?? ''}}" @if(old('category_id')==($category->id ?? '')) selected @endif>{{$category->name ?? 'N/A'}}</option>
                        @endforeach
                    @else
                        <option value="" disabled>No Data Available</option>
                    @endif
                  </select>
                  @error('category_id')
                  <span class="invalid-feedback d-block fw-semibold" role="alert">
                    <strong>{{ $message }}</strong>
                  </span>
                  @enderror
                </div>

                <div class="col-12 col-sm-6">
                  <label for="subcategory_id" class="form-label fw-semibold">SubCategories</label>
                  <select class="form-select rounded-0 @error('subcategory_id') is-invalid @enderror" id="subcategory_id" name="subcategory_id" data-selected="{{ old('subcategory_id') }}">
                    <option value="">Select Subcategory..</option>
                  </select>
                  @error('subcategory_id')
                  <span class="invalid-feedback d-block fw-semibold" role="alert">
                    <strong>{{ $message }}</strong>
                  </span>
                  @enderror
                </div>

                <div class="col-12 col-sm-6">
                  <label for="childcategory_id" class="form-label fw-semibold">Child Categories</label>
                  <select class="form-select rounded-0 @error('childcategory_id') is-invalid @enderror" id="childcategory_id" name="childcategory_id" data-selected="{{ old('childcategory_id') }}">
                    <option value="">Select Childcategory..</option>
                  </select>
                  @error('childcategory_id')
                  <span class="invalid-feedback d-block fw-semibold" role="alert">
                    <strong>{{ $message }}</strong>
                  </span>
                  @enderror
                </div>

                <div class="col-12 col-sm-6">
                  <x-admin.media-picker name="main_media_id" label="Main Image *" category-field="#category_id" />
                  @error('image')
                  <span class="invalid-feedback d-block fw-semibold" role="alert">
                    <strong>{{ $message }}</strong>
                  </span>
                  @enderror
                </div>

                <div class="col-12 col-sm-6">
                  <x-admin.media-picker name="media_ids" label="Gallery Images" :multiple="true" category-field="#category_id" />
                </div>

                <div class="col-12 col-md-4">
                  <x-admin.input name="pro_unit" id="pro_unit" label="Product Unit" :value="old('pro_unit')" />
                </div>

                <div class="col-12 col-md-4">
                  <x-admin.input name="pro_video" id="pro_video" label="Product Video" :value="old('pro_video')" />
                </div>

                <div class="col-12 col-md-4">
                  <label for="document" class="form-label fw-semibold">Document</label>
                  <input type="file" class="form-control rounded-0 @error('document') is-invalid @enderror" name="document" id="document" />
                  @error('document')
                  <span class="invalid-feedback d-block fw-semibold" role="alert">
                    <strong>{{ $message }}</strong>
                  </span>
                  @enderror
                </div>

                <div class="col-sm-12">
                  <div class="card rounded-0 border mb-0">
                    <div class="card-header border-bottom">
                      <div class="fw-semibold">Description *</div>
                    </div>
                    <div class="card-body p-0">
                      <textarea name="description" id="description" class="form-control d-none @error('description') is-invalid @enderror" rows="6">{{ old('description') }}</textarea>
                      <div
                        id="full-editor"
                        class="js-quill-editor border-0 rounded-0"
                        data-quill-toolbar-preset="full"
                        data-quill-theme="snow"
                        data-quill-target="#description"
                        data-quill-initial-html="{{ e((string) old('description')) }}"
                        style="min-height: 260px;"></div>
                      @error('description')
                      <div class="text-danger fw-semibold mt-1 px-3 pb-2">{{ $message }}</div>
                      @enderror
                    </div>
                  </div>
                </div>

                <div class="col-sm-12">
                  <div class="card rounded-0 border">
                    <div class="card-header border-bottom">
                      <h5 class="card-title mb-0 fw-semibold">Attributes / Variants</h5>
                    </div>
                    <div class="card-body mt-3">
                      <div class="row g-3">
                        <div class="col-12 col-lg-6">
                          <div class="form-floating form-floating-outline">
                            <select class="select2 form-select form-select-sm" id="variant_attributes" multiple data-allow-clear="true">
                            <option value=""></option>
                            @if(isset($attributes) && count($attributes) > 0)
                              @foreach($attributes as $a)
                                <option value="{{ $a->id ?? '' }}" data-slug="{{ $a->slug ?? '' }}">{{ $a->name ?? 'N/A' }}</option>
                              @endforeach
                            @else
                              <option value="" disabled>No attributes available</option>
                            @endif
                            </select>
                            <label for="variant_attributes">Attributes</label>
                          </div>
                        </div>
                        <div class="col-12 col-lg-6" id="variant_attribute_values_container"></div>
                      </div>

                      <textarea class="d-none" id="variant_attributes_json">@json(isset($attributes) ? $attributes : [])</textarea>
                      <textarea class="d-none" id="variant_attribute_values_json">@json(isset($attributeValues) ? $attributeValues : [])</textarea>

                      {{-- One reusable media picker per variant row. The row
                           script clones this, rewrites the id and data-field,
                           and posts variant_media_ids[] next to the optional
                           file upload. Kept in a <template> so nothing is
                           initialised before a row exists. --}}
                      <template id="variantMediaPickerTemplate">
                        <div class="media-picker variant-media-picker"
                             data-media-picker
                             data-mode="single"
                             data-field="#variant_media_placeholder"
                             data-selected=""
                             data-picker-url="{{ route('admin.media.picker') }}"
                             data-upload-url="{{ route('admin.media.store') }}"
                             data-media-recent="15"
                             data-media-watermark="{{ \App\Models\WatermarkSetting::current()->auto_apply ? '1' : '0' }}"
                             data-media-bgremove="{{ \App\Models\BackgroundRemovalSetting::current()->auto_apply ? '1' : '0' }}"
                             data-media-bgremove-active="{{ \App\Models\BackgroundRemovalSetting::current()->isActive() ? '1' : '0' }}"
                             data-csrf="{{ csrf_token() }}">
                          <input type="text" id="variant_media_placeholder" name="variant_media_ids[]" value="" class="form-control form-control-sm rounded-0 mb-1" readonly>
                          <div class="btn-group btn-group-sm w-100">
                            <button type="button" class="btn btn-outline-primary rounded-0" data-media-picker-open>
                              <i class="ri ri-image-line me-1"></i> Library
                            </button>
                            <button type="button" class="btn btn-outline-secondary rounded-0" data-media-picker-clear>Clear</button>
                          </div>
                          <div class="media-picker-selected d-flex flex-wrap gap-1 mt-1" data-media-picker-selected></div>
                        </div>
                      </template>

                      <div class="row mt-3">
                        <div class="col-12" id="variants_table" style="display:none">
                          <div class="table-responsive">
                            <table class="table table-bordered table-variants align-middle mb-0 rounded-0">
                              <thead class="table-light">
                                <tr>
                                  <th>Variant</th>
                                  <th>Purchase</th>
                                  <th>Sale</th>
                                  <th>Discount</th>
                                  <th>Image</th>
                                  <th>Stock</th>
                                </tr>
                              </thead>
                              <tbody id="variants_container"></tbody>
                            </table>
                          </div>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>

              </div>
            </div>
          </div>

          <div class="card rounded-0 mb-4">
            <div class="card-header border-bottom">
              <h5 class="card-title mb-0 fw-semibold">Pricing & Inventory</h5>
            </div>
            <div class="card-body">
              <div class="row g-4">
                <div class="col-12 col-md-6 mb-3">
                  <x-admin.input name="purchase_price" id="purchase_price" label="Purchase Price" :value="old('purchase_price')" required />
                </div>

                <div class="col-12 col-md-6 mb-3">
                  <x-admin.input name="new_price" id="new_price" label="Best Price" :value="old('new_price')" required />
                </div>

                <div class="col-12 col-md-6 mb-3">
                  <x-admin.input name="old_price" id="old_price" label="Discounted Price (Old Price)" :value="old('old_price')" />
                </div>

                <div class="col-12 col-md-6 mb-3">
                  <x-admin.input name="stock" id="stock" type="number" label="Stock" :value="old('stock', 0)" required />
                </div>
              </div>
            </div>
          </div>

          <div class="card rounded-0 mb-4">
            <div class="card-header border-bottom">
              <h5 class="card-title mb-0 fw-semibold">Organize & Settings</h5>
            </div>
            <div class="card-body">
              <div class="row g-4">
                <div class="col-12 col-md-6 mb-3">
                  <label for="coupon_ids" class="form-label fw-semibold">Coupons</label>
                  <select class="select2 form-select form-select-sm" name="coupon_ids[]" id="coupon_ids" multiple data-allow-clear="true">
                    <option value=""></option>
                    @if(isset($coupons) && count($coupons) > 0)
                      @foreach($coupons as $coupon)
                        <option value="{{ $coupon->id ?? '' }}">{{ $coupon->code ?? 'N/A' }}</option>
                      @endforeach
                    @else
                      <option value="" disabled>No coupons available</option>
                    @endif
                  </select>
                </div>

                <div class="col-12 col-md-6 mb-3">
                  <label class="form-label fw-semibold">Brands</label>
                  <select class="form-select rounded-0 @error('brand_id') is-invalid @enderror" name="brand_id">
                    <option value="">Select Brand..</option>
                    @if(isset($brands) && count($brands) > 0)
                      @foreach($brands as $value)
                      <option value="{{$value->id ?? ''}}" @if(old('brand_id')==($value->id ?? '')) selected @endif>{{$value->name ?? 'N/A'}}</option>
                      @endforeach
                    @else
                      <option value="" disabled>No brands available</option>
                    @endif
                  </select>
                  @error('brand_id')
                  <span class="invalid-feedback d-block fw-semibold" role="alert">
                    <strong>{{ $message }}</strong>
                  </span>
                  @enderror
                </div>
              </div>

              <div class="row g-4 mt-1">
                <div class="col-12 col-md-4 mb-3">
                  <label class="form-label d-block fw-semibold">Status</label>
                  <div class="form-check form-switch custom-switch-sharp">
                      <input type="checkbox" class="form-check-input rounded-0" value="1" name="status" {{ old('status', 1) ? 'checked' : '' }}>
                      <label class="form-check-label">Active</label>
                  </div>
                </div>

                <div class="col-12 col-md-4 mb-3">
                  <label class="form-label d-block fw-semibold">Hot Deals</label>
                  <div class="form-check form-switch custom-switch-sharp">
                      <input type="checkbox" class="form-check-input rounded-0" value="1" name="topsale" {{ old('topsale') ? 'checked' : '' }}>
                      <label class="form-check-label">Enable</label>
                  </div>
                </div>

                <div class="col-12 col-md-4 mb-3">
                  <label class="form-label d-block fw-semibold">Recommendation</label>
                  <div class="form-check form-switch custom-switch-sharp">
                      <input type="checkbox" class="form-check-input rounded-0" value="1" name="is_recommended" {{ old('is_recommended') ? 'checked' : '' }}>
                      <label class="form-check-label">Enable</label>
                  </div>
                </div>
              </div>
            </div>
          </div>

          @component('backEnd.layouts.partials.collapse-card', ['title' => 'SEO Meta Tags', 'collapseId' => 'seoMetaCollapse', 'toggleText' => 'SEO'])
            @php
              $model = new App\Models\Product();
            @endphp
            @include('backEnd.layouts.partials.seo-meta-form')
          @endcomponent

        </div>
        <div class="d-flex justify-content-end gap-2 mb-4">
          <x-admin.button variant="primary" shape="square" ripple="true" type="submit" form="productForm">
              <i class="ri ri-save-line me-1"></i> Publish Product
          </x-admin.button>
        </div>
        </form>
      </div>
    </div>
  </div>

@endsection

@push('script')
<script src="{{ asset('admin/assets/js/admin-page-product-create.js') }}"></script>
@endpush
