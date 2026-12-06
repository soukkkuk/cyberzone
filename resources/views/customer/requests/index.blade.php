@extends('layouts.customer')
@section('title', 'My request')

@php
    $planNames = \App\Support\PlanType::SHORT;
    $statusColors = ['Pending' => 'warning', 'Approved' => 'success', 'Rejected' => 'danger', 'Cancelled' => 'secondary', 'Expired' => 'secondary'];
@endphp

@section('content')
<h1 class="h3 fw-bold mb-3">My machine request</h1>

@error('request') <div class="alert alert-danger">{{ $message }}</div> @enderror

<div id="requestBox" data-url="{{ route('api.my.request') }}" data-id="{{ $history->first()?->id }}" data-status="{{ $history->first()?->status }}">
@if ($pending)
    <div class="cz-card p-4 mb-4">
        <div class="row align-items-center g-3">
            <div class="col-md-7">
                <span class="badge text-bg-warning mb-2">Waiting for staff</span>
                <h2 class="h4 mb-1">{{ $pending->computer->code }} is held for you</h2>
                <p class="text-muted mb-0">Package: {{ $planNames[$pending->plan_type] }}. Please go to the counter; a staff member will start your session.</p>
            </div>
            <div class="col-md-5 text-md-end">
                <div class="small text-muted">Time left</div>
                <div class="cz-stat cz-accent" id="countdown" data-expires="{{ $pending->expires_at->toIso8601String() }}">--:--</div>
                <form method="post" action="{{ route('my.requests.cancel', $pending->id) }}" onsubmit="return confirm('Cancel this request? The machine will be released.');">
                    @csrf
                    <button class="btn btn-sm btn-outline-danger mt-2">Cancel request</button>
                </form>
            </div>
        </div>
    </div>
@else
    <div class="cz-card p-4 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="h5 mb-1">No pending request</div>
            <div class="text-muted small">{{ $blockReason ?? 'Pick an available machine to send a request.' }}
                @if ($blockReason && str_contains($blockReason, 'unpaid'))
                    <a class="cz-accent" href="{{ route('my.history') }}">Pay it now</a>
                @endif
            </div>
        </div>
        @unless ($blockReason)
            <a class="btn btn-cz" href="{{ route('machines') }}"><i class="bi bi-pc-display"></i> Choose a machine</a>
        @endunless
    </div>
@endif
</div>

<h2 class="h5 cz-section-title mb-3">Recent requests</h2>
<div class="cz-card">
    <div class="table-responsive">
        <table class="table cz-table mb-0 align-middle">
            <thead><tr><th>Time</th><th>Machine</th><th>Package</th><th>Status</th><th>Note</th></tr></thead>
            <tbody>
                @forelse ($history as $r)
                    <tr>
                        <td class="text-nowrap">{{ $r->requested_at->format('d/m/Y H:i') }}</td>
                        <td>{{ $r->computer->code }}</td>
                        <td>{{ $planNames[$r->plan_type] }}</td>
                        <td><span class="badge text-bg-{{ $statusColors[$r->status] }}">{{ $r->status }}</span></td>
                        <td class="small text-muted">{{ $r->reject_reason }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted text-center py-4">No requests yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/my-request.js') }}"></script>
@endpush
