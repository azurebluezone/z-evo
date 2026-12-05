@extends('backEnd.layouts.app')
@section('title','Admin UI Kit')

@section('css')
<style>
    .ui-page .ui-card-header { row-gap: .75rem; }
    .ui-page .ui-actions > .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .35rem;
    }
    .ui-page .ui-search,
    .ui-page .ui-search .form-control { min-width: 0; }

    @media (max-width: 991.98px) {
        .ui-page .ui-actions { width: 100%; }
        .ui-page .ui-actions > .btn { flex: 1 1 0; min-width: 0; }
        .ui-page .ui-search { width: 100%; flex: 1 1 100%; }
        .ui-page .ui-search .form-control { min-width: 0; }
        .ui-page .ui-form-actions > .btn { width: 100%; }
    }

    @media (max-width: 575.98px) {
        .ui-page .ui-actions > .btn { flex: 1 1 100%; }
        .ui-page .ui-search .btn { flex: 1 1 100%; width: 100%; }
        .ui-page .ui-row-actions .btn { width: 2.25rem; height: 2.25rem; }
        .ui-page .ui-table thead { display: none; }
        .ui-page .ui-table tbody tr {
            display: block;
            padding: .5rem 0;
            border-bottom: 1px solid var(--bs-border-color, #e7eaf0);
        }
        .ui-page .ui-table tbody td {
            display: block;
            border: 0;
            padding: 0;
            text-align: left;
        }
        .ui-page .ui-table tbody td .ui-cell {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding: .35rem .75rem;
        }
        .ui-page .ui-table tbody td .ui-cell::before {
            content: attr(data-label);
            font-weight: 600;
            color: #5b6b7c;
        }
    }
</style>
@endsection

@section('content')
<div class="container-fluid ui-page" data-admin-ui-demo>

    <div class="card rounded-0 mb-4" data-ui-section="page-header">
        <div class="card-header ui-card-header d-flex flex-column flex-lg-row justify-content-between align-items-stretch align-items-lg-center bg-white border-bottom py-3">
            <h5 class="mb-0 text-uppercase fw-bold">Admin UI Kit</h5>
            <div class="ui-actions d-flex flex-wrap align-items-center gap-2">
                <x-admin.button variant="outline-secondary" shape="square" href="{{ route('dashboard') }}">
                    <i class="ri ri-arrow-left-line me-1"></i> Dashboard
                </x-admin.button>
                <x-admin.button variant="primary" shape="square" ripple="true" type="button" data-ui-action="confirm">
                    <i class="ri ri-save-line me-1"></i> Primary action
                </x-admin.button>
            </div>
        </div>
    </div>

    <div class="card rounded-0 mb-4" data-ui-section="data-table">
        <div class="card-header ui-card-header d-flex flex-column flex-lg-row justify-content-between align-items-stretch align-items-lg-center bg-white border-bottom py-3">
            <h5 class="mb-0 text-uppercase fw-bold">Records</h5>
            <div class="ui-actions d-flex flex-wrap align-items-center gap-2">
                <form class="ui-search d-flex align-items-center gap-2 m-0" method="get" action="{{ route('admin.ui-demo') }}">
                    <input type="search" name="keyword" class="form-control rounded-0 flex-grow-1"
                           placeholder="Search records" aria-label="Search records" value="{{ request('keyword') }}">
                    <x-admin.button variant="info" shape="square" type="submit">Search</x-admin.button>
                </form>
                <x-admin.button variant="primary" shape="square" href="#">
                    <i class="ri ri-add-line me-1"></i> Create
                </x-admin.button>
            </div>
        </div>
        <div class="card-body p-0">
            {{-- The one canonical grid: server-side search, sort and paging.
                 search=false because the card header owns the single search
                 box. class=ui-table keeps this page's mobile stacked view. --}}
            @include('backEnd.partials.datatable', [
                'id'      => 'uiDemoTable',
                'url'     => route('admin.ui-demo.datatable'),
                'title'   => 'Records',
                'empty'   => 'No records yet.',
                'search'  => false,
                'class'   => 'ui-table',
                'params'  => ['keyword' => request('keyword')],
                'order'   => [[1, 'asc']],
                'columns' => [
                    ['label' => 'SL', 'orderable' => false, 'searchable' => false, 'width' => '8%'],
                    ['label' => 'Name', 'width' => '35%'],
                    ['label' => 'Amount', 'width' => '15%'],
                    ['label' => 'Status', 'width' => '15%'],
                    ['label' => 'Action', 'orderable' => false, 'class' => 'text-end', 'width' => '15%'],
                ],
            ])
        </div>
    </div>

    <div class="card rounded-0 mb-4" data-ui-section="form">
        <div class="card-header border-bottom">
            <h5 class="card-title mb-0 fw-semibold">Record Information</h5>
        </div>
        <div class="card-body">
            <div class="row g-4">
                <div class="col-12 col-sm-6">
                    <x-admin.input name="name" label="Name" required />
                </div>
                <div class="col-12 col-sm-6">
                    <x-admin.select name="type" label="Type" :options="['standard' => 'Standard', 'express' => 'Express']" required />
                </div>
                <div class="col-12 col-sm-6">
                    <x-admin.input name="amount" label="Amount" type="number" step="0.01" required />
                </div>
                <div class="col-12 col-sm-6">
                    <x-admin.input name="date" label="Date" type="date" />
                </div>
                <div class="col-12">
                    <x-admin.textarea name="note" label="Internal note" :rows="3" />
                </div>
            </div>
        </div>
    </div>

    <div class="card rounded-0 mb-4">
        <div class="card-header border-bottom">
            <h5 class="card-title mb-0 fw-semibold">Pricing &amp; Inventory</h5>
        </div>
        <div class="card-body">
            <div class="row g-4">
                <div class="col-12 col-md-3">
                    <x-admin.input name="purchase_price" label="Purchase price" />
                </div>
                <div class="col-12 col-md-3">
                    <x-admin.input name="sale_price" label="Sale price" />
                </div>
                <div class="col-12 col-md-3">
                    <x-admin.input name="old_price" label="Old price" />
                </div>
                <div class="col-12 col-md-3">
                    <x-admin.input name="stock" label="Stock" type="number" />
                </div>
            </div>
        </div>
    </div>

    <div class="card rounded-0 mb-4">
        <div class="card-header border-bottom">
            <h5 class="card-title mb-0 fw-semibold">Organize &amp; Settings</h5>
        </div>
        <div class="card-body">
            <div class="row g-4">
                <div class="col-12 col-md-6">
                    <x-admin.select name="group" label="Group" placeholder="Select group" :options="['1' => 'Group one', '2' => 'Group two']" />
                </div>
                <div class="col-12 col-md-6">
                    <x-admin.switch name="demo_status" label="Active" :checked="true" />
                </div>
            </div>
        </div>
    </div>

    <div class="ui-actions ui-form-actions d-flex flex-wrap justify-content-end gap-2 mb-4">
        <x-admin.button variant="outline-secondary" shape="square" type="reset">Reset</x-admin.button>
        <x-admin.button variant="primary" shape="square" ripple="true" type="button" data-ui-action="confirm">
            <i class="ri ri-save-line me-1"></i> Save
        </x-admin.button>
    </div>

    <div class="card rounded-0 mb-4" data-ui-section="buttons">
        <div class="card-header border-bottom">
            <h5 class="card-title mb-0 fw-semibold">Buttons</h5>
        </div>
        <div class="card-body">
            <div class="d-flex flex-wrap gap-2 mb-3">
                <x-admin.button variant="primary" shape="square">Primary</x-admin.button>
                <x-admin.button variant="success" shape="square">Success</x-admin.button>
                <x-admin.button variant="danger" shape="square">Danger</x-admin.button>
                <x-admin.button variant="outline-secondary" shape="square">Secondary</x-admin.button>
                <x-admin.button variant="outline-primary" shape="square">Outline</x-admin.button>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                <x-admin.button variant="primary" size="sm">Small</x-admin.button>
                <x-admin.button variant="primary">Default</x-admin.button>
                <x-admin.button variant="primary" size="lg">Large</x-admin.button>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <x-admin.button variant="text-secondary" size="sm" shape="icon" href="#" title="Edit" aria-label="Edit">
                    <i class="ri ri-edit-line"></i>
                </x-admin.button>
                <x-admin.button variant="text-danger" size="sm" shape="icon" type="button" title="Delete" aria-label="Delete" data-ui-action="confirm">
                    <i class="ri ri-delete-bin-line"></i>
                </x-admin.button>
                <x-admin.button variant="text-info" size="sm" shape="icon" href="#" title="View" aria-label="View">
                    <i class="ri ri-eye-line"></i>
                </x-admin.button>
            </div>
        </div>
    </div>

    <div class="card rounded-0 mb-4" data-ui-section="feedback">
        <div class="card-header border-bottom">
            <h5 class="card-title mb-0 fw-semibold">Feedback &amp; Confirmation</h5>
        </div>
        <div class="card-body">
            <div class="row g-3 mb-3">
                <div class="col-12 col-lg-6">
                    <div class="alert alert-primary mb-0" role="alert">Saved successfully.</div>
                </div>
                <div class="col-12 col-lg-6">
                    <div class="alert alert-warning mb-0" role="alert">This action cannot be undone.</div>
                </div>
            </div>
            <div class="ui-actions d-flex flex-wrap gap-2">
                <x-admin.button variant="primary" type="button" id="btn-demo-toast">Show toast</x-admin.button>
                <x-admin.button variant="outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#confirmModal">Confirm modal</x-admin.button>
            </div>
        </div>
    </div>

    <div class="card rounded-0 mb-4" data-ui-section="seo">
        <div class="card-header border-bottom">
            <h5 class="card-title mb-0 fw-semibold">SEO</h5>
        </div>
        <div class="card-body">
            <div class="row g-4">
                <div class="col-12">
                    <x-admin.input name="meta_title" label="Meta Title" maxlength="60" />
                </div>
                <div class="col-12">
                    <x-admin.textarea name="meta_description" label="Meta Description" maxlength="160" :rows="3" />
                </div>
                <div class="col-12 col-md-6">
                    <x-admin.input name="meta_keywords" label="Meta Keywords" />
                </div>
                <div class="col-12 col-md-6">
                    <x-admin.select name="robots" label="Robots" :options="['index,follow' => 'Index, Follow', 'noindex,follow' => 'No Index, Follow', 'index,nofollow' => 'Index, No Follow', 'noindex,nofollow' => 'No Index, No Follow']" />
                </div>
                <div class="col-12">
                    <x-admin.input name="canonical" label="Canonical URL" type="url" />
                </div>
            </div>
        </div>
    </div>

    <div class="toast-container position-fixed bottom-0 end-0 p-3">
        <div id="demoToast" class="toast" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="toast-header">
                <strong class="me-auto">Admin</strong>
                <small>now</small>
                <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
            <div class="toast-body">Action completed.</div>
        </div>
    </div>

    <div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="confirmModalLabel">Confirm action</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">Are you sure you want to proceed?</div>
                <div class="modal-footer">
                    <x-admin.button variant="outline-secondary" type="button" data-bs-dismiss="modal">Cancel</x-admin.button>
                    <x-admin.button variant="danger" type="button" data-bs-dismiss="modal" id="btn-confirm-yes">Yes, proceed</x-admin.button>
                </div>
            </div>
        </div>
    </div>

</div>
@endsection

@section('script')
<script>
    (function () {
        'use strict';

        /*
         * The grid redraws its rows after every page or search, so the confirm
         * handler is delegated on the document instead of bound per button.
         */
        document.addEventListener('click', function (event) {
            var button = event.target.closest('[data-ui-action="confirm"]');
            if (!button) {
                return;
            }
            event.preventDefault();
            var modal = document.getElementById('confirmModal');
            if (modal && window.bootstrap && window.bootstrap.Modal) {
                window.bootstrap.Modal.getOrCreateInstance(modal).show();
            }
        });

        var toastButton = document.getElementById('btn-demo-toast');
        var toastElement = document.getElementById('demoToast');
        if (toastButton && toastElement && window.bootstrap && window.bootstrap.Toast) {
            toastButton.addEventListener('click', function () {
                window.bootstrap.Toast.getOrCreateInstance(toastElement).show();
            });
        }
    })();
</script>
@endsection
