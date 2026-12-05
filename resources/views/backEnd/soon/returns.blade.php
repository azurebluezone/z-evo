@extends('backEnd.layouts.app')
@section('title','Returns')

@section('content')
<div class="container-fluid">
  <div class="card rounded-0 mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 bg-white border-bottom py-3">
      <div>
        <h5 class="mb-0 text-uppercase fw-bold">Returns</h5>
        <div class="text-muted small mt-1" data-admin-subtitle>Return requests, their state and restocking.</div>
      </div>
    </div>
  </div>

  <div class="row">
    <div class="col-12">
      <div class="card">
        <div class="card-body">
          <div class="alert alert-secondary mb-0">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <div class="fw-semibold">ReturnsSoon</div>
                <div class="text-muted">This module is planned for the next phase (policy + workflow + ledger integration).</div>
              </div>
              <span class="badge text-bg-secondary">Soon</span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
@endsection
