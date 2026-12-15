@extends('backEnd.layouts.app')
@section('title', 'AI Usage')
@section('content')
@include('backEnd.ai.partials.loading')
@php($rate = $summary['totals']['bdt_rate'] ?? 120)
<div data-ai-admin-page="usage" data-usage-currency="BDT">
    <div class="row g-4 mb-4">
        <div class="col-6 col-lg-3">
            <div class="card h-100"><div class="card-body">
                <div class="text-muted small">Requests (14d)</div>
                <h4 class="mb-0" data-usage-total="requests">{{ number_format($summary['totals']['requests']) }}</h4>
            </div></div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card h-100"><div class="card-body">
                <div class="text-muted small">Cost (14d)</div>
                <h4 class="mb-0" data-usage-total="cost">৳{{ number_format($summary['totals']['cost_bdt'], 2) }}</h4>
            </div></div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card h-100"><div class="card-body">
                <div class="text-muted small">Error rate</div>
                <h4 class="mb-0" data-usage-total="error-rate">{{ number_format($summary['totals']['error_rate'] * 100, 1) }}%</h4>
            </div></div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card h-100"><div class="card-body">
                <div class="text-muted small">p95 latency</div>
                <h4 class="mb-0" data-usage-total="p95">{{ number_format($summary['totals']['p95']) }} ms</h4>
            </div></div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="mb-0">Daily usage &amp; budget</h5>
            @if($summary['caps']['global_exhausted'])
            <span class="badge bg-label-danger">Global budget exhausted</span>
            @elseif($summary['caps']['global_alert'])
            <span class="badge bg-label-warning">Global budget above 80%</span>
            @else
            <span class="badge bg-label-success">Within budget</span>
            @endif
        </div>
        <div class="card-body">
            <p class="mb-3" data-usage-budget-rate="{{ $rate }}">
                Global cap:
                <strong>৳{{ number_format($summary['caps']['global_budget_bdt'], 2) }}</strong>
                spent today:
                <strong data-spent-today>৳{{ number_format($summary['caps']['global_spent_bdt'], 2) }}</strong>
            </p>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Date</th><th>Requests</th><th>Errors</th><th>Cost</th></tr></thead>
                    <tbody>
                        @forelse($summary['daily'] as $day)
                        <tr>
                            <td>{{ $day['date'] }}</td>
                            <td>{{ $day['requests'] }}</td>
                            <td>{{ $day['errors'] }}</td>
                            <td>৳{{ number_format($day['cost'] * $rate, 2) }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="text-center py-4"><i class="icon-base ri ri-inbox-line ri-24px text-muted" aria-hidden="true"></i></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card mb-4" data-usage-provider-table>
        <div class="card-header"><h5 class="mb-0">Per-provider requests</h5></div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Provider</th><th>Requests</th><th>Errors</th><th>Prompt tokens</th><th>Completion tokens</th><th>Cost</th></tr></thead>
                <tbody>
                    @forelse($summary['providers'] as $provider)
                    <tr data-usage-provider="{{ $provider['provider'] }}">
                        <td><code>{{ $provider['provider'] }}</code></td>
                        <td>{{ number_format($provider['requests']) }}</td>
                        <td>{{ number_format($provider['errors']) }}</td>
                        <td>{{ number_format($provider['prompt']) }}</td>
                        <td>{{ number_format($provider['completion']) }}</td>
                        <td>৳{{ number_format($provider['cost_bdt'], 2) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="text-center py-4"><i class="icon-base ri ri-inbox-line ri-24px text-muted" aria-hidden="true"></i></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h5 class="mb-0">Per-feature cost caps</h5></div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Feature</th><th>Budget</th><th>Spent today</th><th>State</th></tr></thead>
                <tbody>
                    @forelse($summary['caps']['features'] as $cap)
                    <tr>
                        <td><code>{{ $cap['key'] }}</code></td>
                        <td>৳{{ number_format($cap['budget_bdt'], 2) }}</td>
                        <td>৳{{ number_format($cap['spent_bdt'], 2) }}</td>
                        <td>
                            @if($cap['exhausted'])
                            <span class="badge bg-label-danger">Capped</span>
                            @elseif($cap['alert'])
                            <span class="badge bg-label-warning">Alert</span>
                            @else
                            <span class="badge bg-label-success">OK</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="text-center py-4"><i class="icon-base ri ri-inbox-line ri-24px text-muted" aria-hidden="true"></i></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
