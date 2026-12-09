#!/usr/bin/env python3
"""
Admin UI canonical sweep.

Replaces the divergent header/search/alert patterns in the backEnd views with
the Materialize template vocabulary kept in work/db:

  * one card header marker: data-admin-header
  * one search component: backEnd/partials/search-form (input-group + icon +
    primary Search button)
  * no subtitle line under a heading (data-admin-subtitle and subtitle=)
  * square, non-uppercase card titles
  * inline status values instead of a second small line

Run:
    python3 scripts/sweep-admin-canonical-ui.py            # apply
    python3 scripts/sweep-admin-canonical-ui.py --check    # verify only

--check exits 0 and prints SWEEP_CLEAN only when applying the same rules would
change nothing.
"""
from __future__ import annotations

import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
BACKEND = ROOT / "resources" / "views" / "backEnd"

# ---------------------------------------------------------------------------
# Rule set 1: explicit block replacements.
# Each row is (relative path, old block, new block, label). The sweep applies
# the block only when the old text is present; when the new text is already
# present it is a no-op. A missing pair is reported as an error so a renamed
# view cannot silently escape the sweep.
# ---------------------------------------------------------------------------
R = "resources/views/backEnd/"

REPLACEMENTS = [
    # --- customer: search lives in the header, one input group ------------
    (
        R + "customer/index.blade.php",
        '''    <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-white border-bottom py-3">
        <h5 class="mb-0 text-uppercase fw-bold">Manage Customers</h5>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <form class="d-flex align-items-center gap-2 m-0" method="get" action="{{ route('customers.index') }}">
                <input type="text" name="keyword" class="form-control rounded-0" placeholder="Search phone/name" value="{{ request('keyword') }}" style="min-width: 220px;">
                <x-admin.button variant="info" shape="square" type="submit">Search</x-admin.button>
            </form>
        </div>
    </div>''',
        '''    <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-white border-bottom py-3" data-admin-header>
        <h5 class="mb-0">Manage Customers</h5>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            @include('backEnd.partials.search-form', [
                'action' => route('customers.index'),
                'placeholder' => 'Search phone or name',
                'label' => 'Search customers',
            ])
        </div>
    </div>''',
        "customer header + search",
    ),
    # --- order: search moves out of the grey strip into the header --------
    (
        R + "order/index.blade.php",
        '''  <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-white border-bottom py-3">
    <h5 class="mb-0 text-uppercase fw-bold">{{ $order_status->name }} Orders</h5>''',
        '''  <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-white border-bottom py-3" data-admin-header>
    <h5 class="mb-0">{{ $order_status->name }} Orders</h5>''',
        "order header",
    ),
    (
        R + "order/index.blade.php",
        '''      @endif

    </div>
  </div>

  <div class="card-body p-0">
    <div class="order-list-toolbar bg-light px-3 py-2 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">
      <span class="text-muted small">Search orders</span>
      <form method="get" action="{{ route('admin.orders', ['slug' => request()->route('slug') ?? 'all']) }}" class="d-flex align-items-center gap-2 m-0">
        <input type="text" name="keyword" class="form-control form-control-sm rounded-0" placeholder="Search invoice/phone" value="{{ request('keyword') }}" style="max-width: 220px;">
        <x-admin.button variant="info" shape="square" size="sm" type="submit">Search</x-admin.button>
      </form>
    </div>

    <div class="offcanvas offcanvas-end" tabindex="-1" id="orderFilters"''',
        '''      @endif

      @include('backEnd.partials.search-form', [
          'action' => route('admin.orders', ['slug' => request()->route('slug') ?? 'all']),
          'placeholder' => 'Search invoice or phone',
          'label' => 'Search orders',
      ])
    </div>
  </div>

  <div class="card-body p-0">
    <div class="offcanvas offcanvas-end" tabindex="-1" id="orderFilters"''',
        "order search into header",
    ),
    # --- brand ------------------------------------------------------------
    (
        R + "brand/index.blade.php",
        '''    <div class="card-header d-flex justify-content-between align-items-center bg-white border-bottom py-3">
        <h5 class="mb-0 text-uppercase fw-bold">Manage Brands</h5>''',
        '''    <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-white border-bottom py-3" data-admin-header>
        <h5 class="mb-0">Manage Brands</h5>''',
        "brand header",
    ),
    (
        R + "brand/index.blade.php",
        '''            <x-admin.button variant="primary" shape="square" ripple="true" href="{{ route('brands.create') }}">
                <i class="ri ri-add-line me-1"></i> Create Brand
            </x-admin.button>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="brand-list-toolbar bg-light px-3 py-2 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span class="text-muted small">Search brands</span>
            <form class="d-flex align-items-center gap-2" method="get" action="{{ route('brands.index') }}">
                <input type="text" name="keyword" class="form-control form-control-sm rounded-0" placeholder="Search brand name" value="{{ request('keyword') }}" style="max-width: 220px;">
                <x-admin.button variant="info" shape="square" size="sm" type="submit">Search</x-admin.button>
            </form>
        </div>
''',
        '''            @include('backEnd.partials.search-form', [
                'action' => route('brands.index'),
                'placeholder' => 'Search brand name',
                'label' => 'Search brands',
            ])
            <x-admin.button variant="primary" shape="square" ripple="true" href="{{ route('brands.create') }}">
                <i class="ri ri-add-line me-1"></i> Create Brand
            </x-admin.button>
        </div>
    </div>

    <div class="card-body p-0">
''',
        "brand search into header",
    ),
    # --- banner -----------------------------------------------------------
    (
        R + "banner/index.blade.php",
        '''    <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-white border-bottom py-3">
        <h5 class="mb-0 text-uppercase fw-bold">Manage Banners</h5>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <a href="{{ route('banners.create') }}" class="btn btn-primary btn-square waves-effect">Create</a>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="banner-list-toolbar bg-light px-3 py-2 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span class="text-muted small"></span>
            <form class="d-flex align-items-center gap-2" method="get" action="{{ route('banners.index') }}">
                <input type="text" name="keyword" class="form-control form-control-sm rounded-0" placeholder="Search banner / category" value="{{ request('keyword') }}" style="max-width: 220px;">
                <x-admin.button variant="info" shape="square" size="sm" type="submit">Search</x-admin.button>
            </form>
        </div>
''',
        '''    <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-white border-bottom py-3" data-admin-header>
        <h5 class="mb-0">Manage Banners</h5>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            @include('backEnd.partials.search-form', [
                'action' => route('banners.index'),
                'placeholder' => 'Search banner or category',
                'label' => 'Search banners',
            ])
            <x-admin.button variant="primary" shape="square" ripple="true" href="{{ route('banners.create') }}">
                <i class="ri ri-add-line me-1"></i> Create Banner
            </x-admin.button>
        </div>
    </div>

    <div class="card-body p-0">
''',
        "banner header + search",
    ),
    # --- category ---------------------------------------------------------
    (
        R + "category/index.blade.php",
        '''    <div class="card-header d-flex justify-content-between align-items-center bg-white border-bottom py-3">
        <h5 class="mb-0 text-uppercase fw-bold">Manage Categories</h5>''',
        '''    <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-white border-bottom py-3" data-admin-header>
        <h5 class="mb-0">Manage Categories</h5>''',
        "category header",
    ),
    (
        R + "category/index.blade.php",
        '''            <x-admin.button variant="primary" shape="square" ripple="true" href="{{ route('categories.create') }}">
                <i class="ri ri-add-line"></i> Create New
            </x-admin.button>
        </div>
    </div>

  <div class="card-body p-0">
        <div class="category-list-toolbar bg-light px-3 py-2 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span class="text-muted small">Search categories</span>
            <form class="d-flex align-items-center gap-2" method="get" action="{{ route('categories.index') }}">
                <input type="text" name="keyword" class="form-control form-control-sm rounded-0" placeholder="Search category name" value="{{ request('keyword') }}" style="max-width: 220px;">
                <x-admin.button variant="info" shape="square" size="sm" type="submit">Search</x-admin.button>
            </form>
        </div>
''',
        '''            @include('backEnd.partials.search-form', [
                'action' => route('categories.index'),
                'placeholder' => 'Search category name',
                'label' => 'Search categories',
            ])
            <x-admin.button variant="primary" shape="square" ripple="true" href="{{ route('categories.create') }}">
                <i class="ri ri-add-line"></i> Create New
            </x-admin.button>
        </div>
    </div>

  <div class="card-body p-0">
''',
        "category search into header",
    ),
    # --- coupon -----------------------------------------------------------
    (
        R + "coupon/index.blade.php",
        '''    <div class="card-header d-flex justify-content-between align-items-center bg-white border-bottom py-3">
        <h5 class="mb-0 text-uppercase fw-bold">Manage Coupons</h5>
        <div class="d-flex gap-2 align-items-center">
            <a href="{{ route('coupons.create') }}" class="btn btn-primary btn-square waves-effect">
                <i class="ri ri-add-line me-1"></i> Create Coupon
            </a>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="coupon-list-toolbar bg-light px-3 py-2 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span class="text-muted small"></span>
            <form class="d-flex align-items-center gap-2" method="get" action="{{ route('coupons.index') }}">
                <input type="text" name="keyword" class="form-control form-control-sm rounded-0" placeholder="Search coupon code" value="{{ request('keyword') }}" style="max-width: 220px;">
                <x-admin.button variant="info" shape="square" size="sm" type="submit">Search</x-admin.button>
            </form>
        </div>
''',
        '''    <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-white border-bottom py-3" data-admin-header>
        <h5 class="mb-0">Manage Coupons</h5>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            @include('backEnd.partials.search-form', [
                'action' => route('coupons.index'),
                'placeholder' => 'Search coupon code',
                'label' => 'Search coupons',
            ])
            <x-admin.button variant="primary" shape="square" ripple="true" href="{{ route('coupons.create') }}">
                <i class="ri ri-add-line me-1"></i> Create Coupon
            </x-admin.button>
        </div>
    </div>

    <div class="card-body p-0">
''',
        "coupon header + search",
    ),
    # --- product: same input group, keeps the bulk-action strip -----------
    (
        R + "product/index.blade.php",
        '''    <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-white border-bottom py-3">
        <div class="d-flex align-items-center gap-2">
            <h5 class="mb-0 text-uppercase fw-bold">Manage Products</h5>
        </div>''',
        '''    <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-white border-bottom py-3" data-admin-header>
        <div class="d-flex align-items-center gap-2">
            <h5 class="mb-0">Manage Products</h5>
        </div>''',
        "product header",
    ),
    (
        R + "product/index.blade.php",
        '''            <form class="d-flex align-items-center gap-2" method="get" action="{{ route('products.index') }}">
                <input type="text" name="keyword" class="form-control rounded-0" placeholder="Search sku, name..." value="{{ request('keyword') }}" style="min-width: 220px;">
                <x-admin.button variant="info" shape="square" type="submit">Search</x-admin.button>
                <div class="dropdown">''',
        '''            <form class="d-flex flex-wrap align-items-center gap-2 admin-search-form" method="get" action="{{ route('products.index') }}" role="search" data-admin-search>
                <div class="input-group admin-search">
                    <span class="input-group-text" aria-hidden="true"><i class="ri ri-search-line"></i></span>
                    <input type="search" name="keyword" class="form-control" placeholder="Search SKU or name" value="{{ request('keyword') }}" aria-label="Search products" autocomplete="off">
                    <button class="btn btn-primary" type="submit">Search</button>
                </div>
                <div class="dropdown">''',
        "product search input group",
    ),
    # --- recommendations --------------------------------------------------
    (
        R + "recommendations/index.blade.php",
        '''  <div class="card-header d-flex justify-content-between align-items-center bg-white border-bottom py-3">
    <h5 class="mb-0 text-uppercase fw-bold">Recommended Products</h5>
    <div class="d-flex gap-2 align-items-center">''',
        '''  <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-white border-bottom py-3" data-admin-header>
    <h5 class="mb-0">Recommended Products</h5>
    <div class="d-flex flex-wrap gap-2 align-items-center">''',
        "recommendations header",
    ),
    (
        R + "recommendations/index.blade.php",
        '''      <form class="d-flex align-items-center gap-2" method="get" action="{{ route('admin.recommendations.index') }}">
        <div class="input-group">
          <span class="input-group-text"><i class="ri ri-search-line"></i></span>
          <input type="text" name="keyword" class="form-control" placeholder="Search products..." value="{{ request('keyword') }}" style="min-width: 200px;">
        </div>
        <x-admin.button variant="outline-primary" type="submit">Search</x-admin.button>
      </form>''',
        '''      @include('backEnd.partials.search-form', [
          'action' => route('admin.recommendations.index'),
          'placeholder' => 'Search products',
          'label' => 'Search recommendations',
      ])''',
        "recommendations search",
    ),
    # --- refunds: alert with the template icon, header marker -------------
    (
        R + "refunds/index.blade.php",
        '''  <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-white border-bottom py-3">
    <h5 class="mb-0 text-uppercase fw-bold">Refunds</h5>''',
        '''  <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-white border-bottom py-3" data-admin-header>
    <h5 class="mb-0">Refunds</h5>''',
        "refunds header",
    ),
    (
        R + "refunds/index.blade.php",
        '''        <div class="alert alert-info mb-0 rounded-0">Approved returns list. Mark refunded after verifying payment.</div>''',
        '''        <div class="alert alert-info d-flex align-items-center gap-2 mb-0 rounded-0" role="alert">
          <i class="icon-base ri ri-information-line" aria-hidden="true"></i>
          <span>Approved returns list. Mark refunded after verifying payment.</span>
        </div>''',
        "refunds alert",
    ),
    # --- ledger: title + actions become the card header; labels inline -----
    (
        R + "inventory/ledger.blade.php",
        '''<div class="row mb-4">
  <div class="col-12 d-flex justify-content-between align-items-center">
    <h4 class="mb-0 text-uppercase fw-bold">Variant Ledger</h4>
    <div class="d-flex gap-2">
      <a href="{{ route('admin.inventory.adjustment', ['variant_id' => $variant->id]) }}" class="btn btn-primary btn-square waves-effect">
        <i class="ri ri-settings-4-line me-1"></i> Adjust
      </a>
      <a href="{{ route('admin.inventory.index') }}" class="btn btn-outline-secondary btn-square waves-effect">
        <i class="ri ri-arrow-left-line me-1"></i> Back
      </a>
    </div>
  </div>
</div>

<div class="row mb-4">
  <div class="col-12">
    <div class="card rounded-0">
      <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between gap-3">''',
        '''<div class="card rounded-0 mb-4">
  <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-white border-bottom py-3" data-admin-header>
    <h5 class="mb-0">Variant Ledger</h5>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <x-admin.button variant="primary" shape="square" ripple="true" href="{{ route('admin.inventory.adjustment', ['variant_id' => $variant->id]) }}">
        <i class="ri ri-settings-4-line me-1"></i> Adjust
      </x-admin.button>
      <x-admin.button variant="outline-secondary" shape="square" ripple="true" href="{{ route('admin.inventory.index') }}">
        <i class="ri ri-arrow-left-line me-1"></i> Back
      </x-admin.button>
    </div>
  </div>
  <div class="card-body">
    <div class="d-flex flex-wrap justify-content-between gap-3">''',
        "ledger header",
    ),
    (
        R + "inventory/ledger.blade.php",
        '''          <div>
            <div class="fw-semibold">Variant</div>
            <div class="text-muted">#{{ $variant->id }} — {{ $variant->sku ?? 'N/A' }} — {{ $variant->product_name ?? 'N/A' }}{{ $variant->title ? ' / ' . $variant->title : '' }}</div>
          </div>''',
        '''          <div class="d-flex align-items-baseline gap-2 ledger-variant-line">
            <span class="fw-semibold text-nowrap">Variant</span>
            <span class="text-muted text-truncate" title="#{{ $variant->id }} — {{ $variant->sku ?? 'N/A' }} — {{ $variant->product_name ?? 'N/A' }}{{ $variant->title ? ' / ' . $variant->title : '' }}">#{{ $variant->id }} — {{ $variant->sku ?? 'N/A' }} — {{ $variant->product_name ?? 'N/A' }}{{ $variant->title ? ' / ' . $variant->title : '' }}</span>
          </div>''',
        "ledger variant inline",
    ),
    (
        R + "inventory/ledger.blade.php",
        '''          <div class="d-flex flex-wrap gap-3">
            <div>
              <div class="fw-semibold">On Hand</div>
              <div class="fw-bold">{{ (int) ($stock->on_hand ?? 0) }}</div>
            </div>
            <div>
              <div class="fw-semibold">Available</div>
              <div class="fw-bold">{{ (int) ($stock->available ?? 0) }}</div>
            </div>
            <div>
              <div class="fw-semibold">Damaged</div>
              <div class="fw-bold text-danger">{{ (int) ($stock->damaged ?? 0) }}</div>
            </div>
            <div>
              <div class="fw-semibold">Reserved (Active TTL)</div>
              <div class="fw-bold text-warning">{{ (int) ($activeReserved ?? 0) }}</div>
            </div>
          </div>''',
        '''          <div class="d-flex flex-wrap align-items-center gap-3">
            <div class="d-flex align-items-center gap-2">
              <span class="text-muted">On Hand</span>
              <span class="fw-bold">{{ (int) ($stock->on_hand ?? 0) }}</span>
            </div>
            <div class="d-flex align-items-center gap-2">
              <span class="text-muted">Available</span>
              <span class="fw-bold">{{ (int) ($stock->available ?? 0) }}</span>
            </div>
            <div class="d-flex align-items-center gap-2">
              <span class="text-muted">Damaged</span>
              <span class="fw-bold text-danger">{{ (int) ($stock->damaged ?? 0) }}</span>
            </div>
            <div class="d-flex align-items-center gap-2">
              <span class="text-muted">Reserved (Active TTL)</span>
              <span class="fw-bold text-warning">{{ (int) ($activeReserved ?? 0) }}</span>
            </div>
          </div>''',
        "ledger stats inline",
    ),
    (
        R + "inventory/ledger.blade.php",
        '''            <x-admin.button variant="success" shape="square" ripple="true" type="submit">
              <i class="ri ri-search-line me-1"></i> Filter
            </x-admin.button>''',
        '''            <x-admin.button variant="primary" shape="square" ripple="true" type="submit">
              <i class="ri ri-search-line me-1"></i> Filter
            </x-admin.button>''',
        "ledger filter button",
    ),
    (
        R + "inventory/ledger.blade.php",
        '''        @endif
      </div>
    </div>
  </div>
</div>''',
        '''        @endif
  </div>
</div>''',
        "ledger closing tags",
    ),
    # --- dashboard: one header marker; no subtitle under a title ----------
    (
        R + "admin/dashboard.blade.php",
        '''        <div class="d-flex flex-column flex-md-row flex-wrap justify-content-between align-items-start align-items-md-center gap-2 mb-3 no-print">''',
        '''        <div class="d-flex flex-column flex-md-row flex-wrap justify-content-between align-items-start align-items-md-center gap-2 mb-3 no-print" data-admin-header>''',
        "dashboard header marker",
    ),
    (
        R + "admin/dashboard.blade.php",
        '''                            <h5 class="mb-0">Live Visitors</h5>''',
        '''                            <h5 class="mb-0">Live Visitors <span class="badge bg-label-primary ms-1">{{ number_format($liveVisitorsCount) }} live</span></h5>''',
        "dashboard live visitors title",
    ),
    (
        R + "admin/dashboard.blade.php",
        '''                        <p class="card-subtitle mb-0">Total {{ number_format($liveVisitorsCount) }} Visitors Are Live</p>
''',
        '''''',
        "dashboard live visitors subtitle",
    ),
    (
        R + "admin/dashboard.blade.php",
        '''                            <h5 class="mb-1">Weekly Sales</h5>''',
        '''                            <h5 class="mb-1">Weekly Sales <span class="badge bg-label-success ms-1">৳{{ number_format((float) ($weekly_sales_widget['total_revenue'] ?? 0)) }}</span></h5>''',
        "dashboard weekly sales title",
    ),
    (
        R + "admin/dashboard.blade.php",
        '''                        <p class="mb-0 card-subtitle">Total ৳{{ number_format((float) ($weekly_sales_widget['total_revenue'] ?? 0)) }} Sales</p>
''',
        '''''',
        "dashboard weekly sales subtitle",
    ),
    (
        R + "admin/dashboard.blade.php",
        '''                                        <div class="timeline-header mb-1 align-items-start justify-content-between d-flex flex-nowrap gap-2">
                                            <h6 class="mb-0">
                                                <span class="badge bg-label-{{ $pointColor }} rounded-3 me-1"
                                                      aria-hidden="true"><i class="icon-base ri {{ $eventIcon }}"></i></span>
                                                <span>{{ $eventName }}</span>
                                            </h6>
                                            <small class="text-body-secondary text-nowrap">{{ $created }}</small>
                                        </div>
                                        @if($url)
                                            <p class="mb-0 small text-body-secondary text-break">{{ $url }}</p>
                                        @endif''',
        '''                                        <div class="timeline-header mb-0 align-items-center justify-content-between d-flex flex-nowrap gap-2">
                                            <h6 class="mb-0 d-flex align-items-center gap-1 min-w-0">
                                                <span class="badge bg-label-{{ $pointColor }} rounded-3 me-1"
                                                      aria-hidden="true"><i class="icon-base ri {{ $eventIcon }}"></i></span>
                                                <span class="text-truncate">{{ $eventName }}</span>
                                                @if($url)
                                                    <span class="small text-body-secondary text-truncate d-none d-sm-inline" title="{{ $url }}">{{ \\Illuminate\\Support\\Str::limit($url, 40) }}</span>
                                                @endif
                                            </h6>
                                            <small class="text-body-secondary text-nowrap">{{ $created }}</small>
                                        </div>''',
        "dashboard social feed inline URL",
    ),
    (
        R + "admin/dashboard.blade.php",
        '''                            <div class="flex-grow-1">
                                <h6 class="mb-0">Failed Login Attempts (1h)</h6>
                                <small class="{{ $failed_login_attempts > 5 ? 'text-danger' : 'text-muted' }}">
                                    {{ $failed_login_attempts }} failed attempts detected
                                </small>
                            </div>''',
        '''                            <div class="flex-grow-1 d-flex flex-wrap align-items-center gap-2">
                                <h6 class="mb-0">Failed Login Attempts (1h)</h6>
                                <span class="badge {{ $failed_login_attempts > 0 ? 'bg-label-warning' : 'bg-label-success' }}">{{ $failed_login_attempts }} detected</span>
                            </div>''',
        "dashboard failed login inline",
    ),
    (
        R + "admin/dashboard.blade.php",
        '''                            <div class="flex-grow-1">
                                <h6 class="mb-0">Abnormal Orders (5min)</h6>
                                <small class="{{ count($abnormal_orders ?? []) > 0 ? 'text-danger' : 'text-muted' }}">
                                    {{ count($abnormal_orders ?? []) }} suspicious patterns detected
                                </small>
                            </div>''',
        '''                            <div class="flex-grow-1 d-flex flex-wrap align-items-center gap-2">
                                <h6 class="mb-0">Abnormal Orders (5min)</h6>
                                <span class="badge {{ count($abnormal_orders ?? []) > 0 ? 'bg-label-danger' : 'bg-label-success' }}">{{ count($abnormal_orders ?? []) }} detected</span>
                            </div>''',
        "dashboard abnormal orders inline",
    ),
    # --- styles: the blunt h4 + p subtitle hider is replaced by markup ----
    (
        "resources/views/backEnd/layouts/partials/styles.blade.php",
        '''<!-- Admin page subtitles: hides the muted paragraph under each page heading in
     one place. Scoped to the h4 sibling so empty-state text stays visible. -->
<link rel="stylesheet" href="{{ asset('admin/assets/css/admin-page-subtitles.css') }}" />

''',
        '''''',
        "remove subtitle hider",
    ),
]

# ---------------------------------------------------------------------------
# Rule set 2: global cleanup that applies to every backEnd blade.
# ---------------------------------------------------------------------------
DATA_SUBTITLE_SELF = re.compile(r"[ \t]*<[^>]*data-admin-subtitle[^>]*/>[ \t]*\r?\n")
DATA_SUBTITLE_BLOCK = re.compile(
    r"[ \t]*<([a-zA-Z][\w-]*)\b[^>]*data-admin-subtitle[^>]*>.*?</\1>[ \t]*\r?\n",
    re.S,
)
SUBTITLE_PROP = re.compile(r"\s+:?subtitle\s*=\s*(?:\"[^\"]*\"|'[^']*')")
UPPERCASE_TITLE = re.compile(r"\s+text-uppercase\s+fw-bold\b")
KEYWORD_STYLE = re.compile(r"\s+style=\"[^\"]*\"")


def global_cleanup(text: str) -> str:
    text = DATA_SUBTITLE_SELF.sub("", text)
    text = DATA_SUBTITLE_BLOCK.sub("", text)
    text = SUBTITLE_PROP.sub("", text)
    text = UPPERCASE_TITLE.sub("", text)

    lines = text.splitlines(keepends=True)
    for index, line in enumerate(lines):
        if 'name="keyword"' in line:
            lines[index] = KEYWORD_STYLE.sub("", line)
    return "".join(lines)


def main() -> int:
    check_only = "--check" in sys.argv
    errors: list[str] = []
    pending: dict[Path, str] = {}

    # Load every blade once, then apply the explicit blocks and the global
    # cleanup in memory. --check compares the result with the disk state.
    files: dict[Path, str] = {}
    for path in BACKEND.rglob("*.blade.php"):
        files[path] = path.read_text(encoding="utf-8")

    for rel_path, old, new, label in REPLACEMENTS:
        path = ROOT / rel_path
        if path not in files:
            errors.append(f"MISSING {rel_path} ({label})")
            continue
        text = files[path]
        if old in text:
            files[path] = text.replace(old, new, 1)
        elif new not in text:
            errors.append(f"PATTERN_NOT_FOUND {rel_path} ({label})")

    for path, text in list(files.items()):
        files[path] = global_cleanup(text)

    for path, text in files.items():
        if text != path.read_text(encoding="utf-8"):
            pending[path] = text

    if errors:
        for error in errors:
            print(error, file=sys.stderr)
        print("SWEEP_FAILED", file=sys.stderr)
        return 1

    if check_only:
        if pending:
            for path in sorted(pending):
                print(f"WOULD_CHANGE {path.relative_to(ROOT)}", file=sys.stderr)
            print("SWEEP_DIRTY", file=sys.stderr)
            return 1
        print("SWEEP_CLEAN")
        return 0

    for path, text in sorted(pending.items()):
        path.write_text(text, encoding="utf-8")
        print(f"updated {path.relative_to(ROOT)}")
    print(f"SWEEP_APPLIED {len(pending)} file(s)")
    return 0


if __name__ == "__main__":
    sys.exit(main())
