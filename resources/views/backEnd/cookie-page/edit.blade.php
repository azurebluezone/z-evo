{{--
    Admin editor for the public cookie page.

    Editable: title, intro and the rich-text body. That copy is printed at the
    top of the public page; the retention statement, consent controls and the
    cookie table stay in code and are rendered BELOW it, so the business can
    explain its own policy without editing away the privacy truth.

    The status button is the only consent control here. Its warning is Bengali
    on purpose and lives only in this Blade: the database stores the boolean
    state, never this copy.
--}}
@extends('backEnd.layouts.app')
@section('title', 'Cookie Page')

@section('content')
@php
    $consentOn = (bool) ($cookiePage->consent_enabled ?? true);
@endphp

<div class="row">
    <div class="col-12">
        <div class="card rounded-0 mb-4">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 bg-white border-bottom py-3">
                <div>
                    <h5 class="mb-0 text-uppercase fw-bold">Cookie Page</h5>
                    <div class="text-muted small mt-1">
                        Your copy renders first. The default retention, consent controls and cookie table below it come from code and always stay.
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <button type="button"
                            class="btn btn-sm btn-square {{ $consentOn ? 'btn-outline-success' : 'btn-outline-danger' }}"
                            data-bs-toggle="modal" data-bs-target="#cookieConsentModal"
                            title="Cookie consent status">
                        <i class="ri {{ $consentOn ? 'ri-checkbox-circle-line' : 'ri-close-circle-line' }} me-1"></i>
                        Consent: {{ $consentOn ? 'On' : 'Off' }}
                    </button>

                    <a href="{{ route('consent.page') }}" target="_blank" rel="noopener"
                       class="btn btn-outline-secondary btn-square btn-sm">
                        <i class="ri ri-external-link-line me-1"></i> View page
                    </a>

                    <x-admin.button variant="primary" shape="square" size="sm" ripple="true" type="submit" form="cookiePageForm">
                        <i class="ri ri-save-line me-1"></i> Update
                    </x-admin.button>
                </div>
            </div>
        </div>

        <div class="card rounded-0">
            <div class="card-body">
                <form action="{{ route('cookie-page.update') }}" method="POST" id="cookiePageForm">
                    @csrf

                    <div class="row">
                        <div class="col-12 col-md-6">
                            <div class="form-group mb-3">
                                <label for="title" class="form-label fw-semibold">Page title *</label>
                                <input type="text"
                                       class="form-control rounded-0 @error('title') is-invalid @enderror"
                                       name="title" id="title"
                                       value="{{ old('title', $cookiePage->title) }}"
                                       maxlength="120" required>
                                @error('title')
                                    <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                                @enderror
                            </div>
                        </div>

                        <div class="col-12 col-md-6">
                            <div class="form-group mb-3">
                                <label for="intro" class="form-label fw-semibold">Intro</label>
                                <textarea class="form-control rounded-0 @error('intro') is-invalid @enderror"
                                          name="intro" id="intro" rows="3" maxlength="1000"
                                          placeholder="One or two sentences shown under the page title.">{{ old('intro', $cookiePage->intro) }}</textarea>
                                @error('intro')
                                    <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                                @enderror
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="form-group mb-3">
                                <label for="body" class="form-label fw-semibold">Your policy text</label>
                                <textarea class="form-control d-none @error('body') is-invalid @enderror"
                                          name="body" id="body" rows="8">{{ old('body', $cookiePage->body) }}</textarea>
                                <div id="body-editor"
                                     class="js-quill-editor"
                                     data-quill-theme="snow"
                                     data-quill-toolbar-preset="full"
                                     data-quill-target="#body"
                                     data-quill-placeholder="Write the shop's cookie policy in your own words..."
                                     data-quill-initial-html="{{ e((string) old('body', $cookiePage->body)) }}"
                                     style="min-height: 300px;"></div>
                                @error('body')
                                    <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                                @enderror
                                <div class="form-text">
                                    This text appears in the top section of the public page. Leave it empty and the shop
                                    renders its own default copy. The default retention statement, consent controls and
                                    cookie table are generated from code and stay below your text either way.
                                </div>
                            </div>
                        </div>
                    </div>

                    <x-admin.button variant="success" shape="square" type="submit">
                        <i class="ri ri-save-line me-1"></i> Save cookie page
                    </x-admin.button>
                </form>
            </div>
        </div>

        <div class="modal fade" id="cookieConsentModal" tabindex="-1" aria-labelledby="cookieConsentModalLabel" aria-hidden="true" lang="bn">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content rounded-0">
                    <div class="modal-header border-bottom">
                        <h5 class="modal-title" id="cookieConsentModalLabel">আসসালামু আলাইকুম</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        @if($consentOn)
                            <p class="mb-2">
                                ভাইয়া, যদি আপনি কুকি কনসেন্ট বন্ধ করতে চান, সেক্ষেত্রে ডিজিটাল ইউইউআইডি ও সেশন কুকি
                                সংরক্ষণ করা সম্ভব হবে না। কুকির সাথে সাথে Social media platforms Server-side tracking বন্ধ হয়ে যাবে।
                            </p>
                            <p class="mb-0">
                                কেননা আমাদের উদ্দেশ্য বিজনেস, আমরা কারো প্রাইভেসি নিয়ে লুকোচুরি করতে পারি না। তাই
                                বন্ধ করার আগে একবার নিশ্চিত হয়ে নিন। বন্ধ করলে পাবলিক কুকি পেজে কনসেন্ট কন্ট্রোল আর
                                ডিফল্ট রিটেনশন লেখাটি আর দেখানো হবে না।
                            </p>
                        @else
                            <p class="mb-0">
                                কুকি কনসেন্ট এখন বন্ধ আছে। এ অবস্থায় সেশন ও ইউইউআইডি সংরক্ষণ হয় না, তাই পাবলিক
                                পেজেও কনসেন্ট কন্ট্রোল আর ডিফল্ট রিটেনশন লেখাটি দেখানো হচ্ছে না। আবার চালু করলে
                                সেগুলো ফিরে আসবে।
                            </p>
                        @endif
                    </div>
                    <div class="modal-footer border-top">
                        <button type="button" class="btn btn-outline-secondary btn-square" data-bs-dismiss="modal">
                            {{ $consentOn ? 'আরও ভাবি' : 'বন্ধ রাখি' }}
                        </button>
                        <form method="POST" action="{{ route('cookie-page.consent') }}" class="m-0">
                            @csrf
                            <button type="submit" class="btn {{ $consentOn ? 'btn-danger' : 'btn-success' }} btn-square">
                                {{ $consentOn ? 'হ্যাঁ, কনসেন্ট বন্ধ করুন' : 'কনসেন্ট আবার চালু করুন' }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
