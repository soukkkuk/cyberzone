@extends('layouts.admin')
@section('title', 'Machine requests')

@php
    use App\Support\PlanType;
    $colors = ['Approved' => 'success', 'Rejected' => 'danger', 'Cancelled' => 'secondary', 'Expired' => 'secondary'];
@endphp

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="h5 mb-0">Pending <span class="badge text-bg-warning">{{ $pending->count() }}</span></h2>
    <span class="small text-muted">Requests expire automatically after the hold time. This page refreshes every 15 seconds.</span>
</div>

<div class="row g-3 mb-4">
    @forelse ($pending as $r)
        <div class="col-md-6 col-xl-4">
            <div class="adm-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="h4 mb-0">{{ $r->computer_code }}</div>
                        <div class="small text-muted">{{ PlanType::short($r->plan_type) }}</div>
                    </div>
                    <div class="text-end">
                        <div class="small text-muted">Expires</div>
                        <div class="fw-semibold text-warning">{{ substr($r->expires_at, 11, 5) }}</div>
                    </div>
                </div>
                <hr class="border-secondary-subtle">
                <div class="fw-semibold">{{ $r->full_name }}</div>
                <div class="small text-muted mb-3">{{ $r->customer_code }} · {{ $r->phone }} · sent {{ substr($r->requested_at, 11, 5) }}</div>

                <div class="d-flex gap-2">
                    @can('session.open')
                        <a class="btn btn-sm btn-success flex-grow-1" href="{{ route('admin.sessions.create', ['request' => $r->id]) }}"><i class="bi bi-play-fill"></i> Approve &amp; start</a>
                    @endcan
                    <button class="btn btn-sm btn-outline-danger" type="button" data-bs-toggle="collapse" data-bs-target="#reject{{ $r->id }}">Reject</button>
                </div>
                <form class="collapse mt-2" id="reject{{ $r->id }}" method="post" action="{{ route('admin.requests.reject', $r->id) }}">
                    @csrf
                    <div class="input-group input-group-sm">
                        <input class="form-control" name="reason" placeholder="Reason (shown to the customer)" required maxlength="255">
                        <button class="btn btn-danger">Confirm</button>
                    </div>
                </form>
            </div>
        </div>
    @empty
        <div class="col-12"><div class="adm-card p-4 text-center text-muted">No pending requests.</div></div>
    @endforelse
</div>

<h2 class="h6 text-muted text-uppercase">Recently handled</h2>
<div class="adm-card">
    <div class="table-responsive">
        <table class="table adm-table align-middle">
            <thead><tr><th>Sent</th><th>Machine</th><th>Customer</th><th>Package</th><th>Status</th><th>By</th><th>Reason</th></tr></thead>
            <tbody>
                @forelse ($recent as $r)
                    <tr>
                        <td class="text-nowrap">{{ substr($r->requested_at, 0, 16) }}</td>
                        <td>{{ $r->computer_code }}</td>
                        <td>{{ $r->full_name }}</td>
                        <td>{{ PlanType::short($r->plan_type) }}</td>
                        <td><span class="badge text-bg-{{ $colors[$r->status] ?? 'secondary' }}">{{ $r->status }}</span></td>
                        <td class="small">{{ $r->handled_by_email ?? '—' }}</td>
                        <td class="small text-muted">{{ $r->reject_reason }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-3">Nothing yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<script>
    // Tự tải lại để thấy yêu cầu mới (trừ khi đang gõ lý do từ chối)
    setInterval(function () {
        if (!document.querySelector('.collapse.show')) location.reload();
    }, 15000);
</script>
@endpush
