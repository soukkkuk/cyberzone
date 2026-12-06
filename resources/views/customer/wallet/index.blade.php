@extends('layouts.customer')
@section('title', 'My wallet')

@php
    $typeLabels = [
        'TopUpOnline' => 'Online top-up', 'TopUpCash' => 'Cash top-up at counter', 'Payment' => 'Payment',
        'Refund' => 'Refund', 'AdjustmentIn' => 'Adjustment (+)', 'AdjustmentOut' => 'Adjustment (−)',
    ];
@endphp

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 fw-bold mb-0">My wallet</h1>
    @can('self.topup')
        <a class="btn btn-cz" href="{{ route('my.wallet.topup') }}"><i class="bi bi-plus-circle"></i> Top up</a>
    @endcan
</div>

<div class="row g-3 mb-4">
    <div class="col-md-5">
        <div class="cz-card p-4 h-100">
            <div class="small text-muted">Balance</div>
            <div class="cz-stat cz-accent">{{ number_format($customer->wallet->balance) }} <span class="fs-6">VND</span></div>
            <div class="small text-muted">Use it to pay invoices and food orders.</div>
            <hr class="border-secondary-subtle">
            <div class="small text-muted">Loyalty points</div>
            <div class="h4 mb-0"><i class="bi bi-star-fill text-warning"></i> {{ number_format($customer->points) }}</div>
            <div class="small text-muted">1 point for every 10,000 VND you pay.</div>
        </div>
    </div>
    <div class="col-md-7">
        <div class="cz-card p-4 h-100">
            <div class="d-flex justify-content-between">
                <div>
                    <div class="small text-muted">Membership tier</div>
                    <div class="h4 mb-0"><i class="bi bi-award cz-accent"></i> {{ $customer->tier->name }}
                        <span class="fs-6 text-muted">· {{ $customer->tier->discount_percent }}% off play time</span></div>
                </div>
                <div class="text-end">
                    <div class="small text-muted">Total topped up</div>
                    <div class="fw-semibold">{{ number_format($customer->total_topup) }} VND</div>
                </div>
            </div>
            @if ($nextTier)
                @php $pct = min(100, (int) floor($customer->total_topup * 100 / max(1, $nextTier->min_total_topup))); @endphp
                <div class="progress mt-3" role="progressbar" style="height:.6rem" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100">
                    <div class="progress-bar bg-success" style="width: {{ $pct }}%"></div>
                </div>
                <div class="small text-muted mt-2">Top up {{ number_format($nextTier->remaining) }} VND more to reach {{ $nextTier->name }} ({{ $nextTier->discount_percent }}% off).</div>
            @else
                <div class="small cz-accent mt-3">You are at the highest tier.</div>
            @endif
        </div>
    </div>
</div>

<h2 class="h5 cz-section-title mb-3">Transaction history</h2>
<div class="cz-card">
    <div class="table-responsive">
        <table class="table cz-table mb-0 align-middle">
            <thead><tr><th>Time</th><th>Type</th><th>Note</th><th class="text-end">Amount</th><th class="text-end">Balance after</th></tr></thead>
            <tbody>
                @forelse ($transactions as $t)
                    <tr>
                        <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($t->created_at)->format('d/m/Y H:i') }}</td>
                        <td>{{ $typeLabels[$t->txn_type] ?? $t->txn_type }}</td>
                        <td class="small text-muted">{{ $t->note }}</td>
                        <td class="text-end fw-semibold text-nowrap {{ $t->amount > 0 ? 'text-success' : 'text-danger' }}">{{ $t->amount > 0 ? '+' : '−' }}{{ number_format(abs($t->amount)) }}</td>
                        <td class="text-end text-nowrap">{{ number_format($t->balance_after) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted text-center py-4">No transactions yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $transactions->links('pagination::bootstrap-5') }}</div>

<h2 class="h5 cz-section-title mt-4 mb-3">Points history</h2>
<div class="cz-card">
    <div class="table-responsive">
        <table class="table cz-table mb-0 align-middle">
            <thead><tr><th>Time</th><th>Reason</th><th class="text-end">Points</th></tr></thead>
            <tbody>
                @forelse ($points as $pt)
                    <tr><td class="text-nowrap">{{ substr($pt->created_at, 0, 16) }}</td><td>{{ $pt->reason }}</td><td class="text-end text-warning">+{{ $pt->points }}</td></tr>
                @empty
                    <tr><td colspan="3" class="text-muted text-center py-3">No points yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
