@extends('backEnd.layouts.app')
@section('title','Attributes')

@section('content')
<div class="container-fluid">
  <div class="card rounded-0 mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 bg-white border-bottom py-3">
      <div>
        <h5 class="mb-0 text-uppercase fw-bold">Attributes</h5>
        <div class="text-muted small mt-1" data-admin-subtitle>Product attributes and the values they accept.</div>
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
                <div class="fw-semibold">AttributesSoon</div>
                <div class="text-muted">Attribute sets and the variant generator UI are planned for the next phase. The S3 ledger and variant foundation are already in place.</div>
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
