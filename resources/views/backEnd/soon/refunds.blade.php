@extends('backEnd.layouts.app')
@section('title','Refunds')

@section('content')
<div class="container-fluid">
  <div class="card rounded-0 mb-4">
    <div class="card-header header-elements" data-admin-header>
      <div>
        <h5 class="mb-0">Refunds</h5>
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
                <div class="fw-semibold">RefundsSoon</div>
                <div class="text-muted">This module is planned for the next phase (payment reconciliation + audit log).</div>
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
