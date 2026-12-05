@extends('backEnd.layouts.app')
@section('title','Website SEO')

@section('content')
<x-admin.page-header title="Website SEO">
    <x-admin.button variant="primary" shape="square" ripple="true" type="submit" form="seoForm">
        <i class="ri ri-save-line me-1"></i> Submit
    </x-admin.button>
</x-admin.page-header>

<div class="card rounded-0">

    <div class="card-body">
        <form id="seoForm" action="{{ route('admin.website-setup.seo.update') }}" method="POST" enctype="multipart/form-data">
            @csrf

            @php
                $model = $settings;
            @endphp
            @component('backEnd.layouts.partials.collapse-card', ['title' => 'SEO Meta Tags', 'collapseId' => 'seoMetaCollapse', 'toggleText' => 'SEO'])
                @include('backEnd.layouts.partials.seo-meta-form')
            @endcomponent
        </form>
    </div>
</div>
@endsection
