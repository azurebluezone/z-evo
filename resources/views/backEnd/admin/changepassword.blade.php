@extends('backEnd.layouts.app')
@section('title','Change Password')
@section('content')
<div class="row">
    <div class="col-12">
        {{-- TOP HEADER CARD --}}

        {{-- FORM CARD --}}
        <div class="app-ecommerce">
            <div class="card rounded-0">
                <div class="card-body">
                    <form action="{{ route('new_password') }}" method="POST" class="row g-4" data-parsley-validate="" id="changePasswordForm">
                        @csrf
                        <div class="col-12 col-md-6">
                            <div class="form-group mb-3">
                                <label for="old_password" class="form-label fw-semibold">Old Password *</label>
                                <div class="input-group">
                                    <input type="password" class="form-control rounded-0 @error('old_password') is-invalid @enderror" name="old_password" id="old_password" placeholder="Enter old password" required="">
                                    <x-admin.button variant="outline-secondary" class="toggle-password rounded-0" type="button"
                                        data-target="#old_password" data-label="old password"
                                        aria-controls="old_password" aria-label="Show old password" aria-pressed="false">
                                        <i aria-hidden="true" class="ri ri-eye-off-line"></i>
                                    </x-admin.button>
                                </div>
                                @error('old_password')
                                <span class="invalid-feedback d-block fw-semibold" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                                @enderror
                            </div>
                        </div>
                        <!-- col end -->
                        <div class="col-12 col-md-6">
                            <div class="form-group mb-3">
                                <label for="new_password" class="form-label fw-semibold">New Password *</label>
                                <div class="input-group">
                                    <input type="password" class="form-control rounded-0 @error('new_password') is-invalid @enderror" name="new_password" id="new_password" placeholder="Enter new password" required="">
                                    <x-admin.button variant="outline-secondary" class="toggle-password rounded-0" type="button"
                                        data-target="#new_password" data-label="new password"
                                        aria-controls="new_password" aria-label="Show new password" aria-pressed="false">
                                        <i aria-hidden="true" class="ri ri-eye-off-line"></i>
                                    </x-admin.button>
                                </div>
                                @error('new_password')
                                <span class="invalid-feedback d-block fw-semibold" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                                @enderror
                            </div>
                        </div>
                        <!-- col end -->
                        <div class="col-12 col-md-6">
                            <div class="form-group mb-3">
                                <label for="confirm_password" class="form-label fw-semibold">Confirm Password *</label>
                                <div class="input-group">
                                    <input type="password" class="form-control rounded-0 @error('confirm_password') is-invalid @enderror" name="confirm_password" id="confirm_password" placeholder="Confirm new password" required="">
                                    <x-admin.button variant="outline-secondary" class="toggle-password rounded-0" type="button"
                                        data-target="#confirm_password" data-label="confirm password"
                                        aria-controls="confirm_password" aria-label="Show confirm password" aria-pressed="false">
                                        <i aria-hidden="true" class="ri ri-eye-off-line"></i>
                                    </x-admin.button>
                                </div>
                                @error('confirm_password')
                                <span class="invalid-feedback d-block fw-semibold" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                                @enderror
                            </div>
                        </div>
                        <!-- col end -->
                            <div class="d-flex justify-content-end gap-2 mb-4">
          <x-admin.button variant="primary" shape="square" ripple="true" type="submit" form="changePasswordForm">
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

@section('script')
<script src="{{ asset('admin/assets/js/admin-page-admin-changepassword.js') }}"></script>
@endsection
