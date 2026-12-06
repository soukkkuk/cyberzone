@extends('layouts.customer')
@section('title', 'History')

@php
    use App\Support\PlanType;
    $colors = ['Open' => 'info', 'Unpaid' => 'warning', 'Paid' => 'success', 'Cancelled' => 'secondary'];
@endphp

@section('content')
<h1 class="h3 fw-bold mb-3">My history</h1>

@foreach ($unpaid as $u)
    <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><strong>{{ $u->invoice_code }}</strong> is unpaid: {{ number_format($u->total_amount - $u->paid_amount) }} VND. You cannot request a machine until it is paid.</span>
        <a class="btn btn-sm btn-dark" href="{{ route('my.history.show', $u->id) }}">Pay now</a>
    </div>
@endforeach

<h2 class="h5 cz-section-title mb-2">Invoices &amp; play sessions</h2>
<div class="cz-card mb-2">
    <div class="table-responsive">
        <table class="table cz-table mb-0 align-middle">
            <thead><tr><th>Invoice</th><th>Machine</th><th>Package</th><th>Time</th><th class="text-end">Total</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse ($invoices as $i)
                    <tr>
                        <td class="fw-semibold">{{ $i->invoice_code }}</td>
                        <td>{{ $i->computer_code ?? 'Take-away' }}</td>
                        <td>{{ $i->plan_type ? PlanType::short($i->plan_type) : 'Food & drinks' }}</td>
                        <td class="small text-nowrap">{{ substr($i->started_at ?? $i->created_at, 0, 16) }}@if ($i->ended_at) → {{ substr($i->ended_at, 11, 5) }}@endif</td>
                        <td class="text-end">{{ number_format($i->total_amount) }}</td>
                        <td><span class="badge text-bg-{{ $colors[$i->status] }}">{{ $i->status === 'Open' ? 'Playing' : $i->status }}</span></td>
                        <td class="text-end"><a class="btn btn-sm btn-cz-outline" href="{{ route('my.history.show', $i->id) }}">Details</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">No invoices yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mb-4">{{ $invoices->links('pagination::bootstrap-5') }}</div>

<h2 class="h5 cz-section-title mb-2">Recent payments</h2>
<div class="cz-card">
    <div class="table-responsive">
        <table class="table cz-table mb-0 align-middle">
            <thead><tr><th>Time</th><th>Payment</th><th>Invoice</th><th>Method</th><th class="text-end">Amount</th></tr></thead>
            <tbody>
                @forelse ($payments as $p)
                    <tr>
                        <td class="text-nowrap">{{ substr($p->paid_at, 0, 16) }}</td>
                        <td>{{ $p->payment_code }}</td>
                        <td>{{ $p->invoice_code }}</td>
                        <td>{{ $p->method }}{{ $p->purpose === 'ComboPrepaid' ? ' (combo prepaid)' : '' }}</td>
                        <td class="text-end">{{ number_format($p->amount) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">No payments yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
