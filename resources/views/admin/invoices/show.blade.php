@extends('layouts.admin')
@section('title', 'Invoice '.$invoice->invoice_code)

@php
    use App\Support\PlanType;
    $remaining = $invoice->total_amount - $invoice->paid_amount;
    $colors = ['Open' => 'info', 'Unpaid' => 'warning', 'Paid' => 'success', 'Cancelled' => 'secondary'];
@endphp

@section('content')
<a class="small text-muted text-decoration-none" href="{{ route('admin.invoices', ['status' => $invoice->status]) }}"><i class="bi bi-arrow-left"></i> Invoices</a>

<div class="row g-3 mt-1">
    <div class="col-lg-7">
        <div class="adm-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div>
                    <h2 class="h4 mb-0">{{ $invoice->invoice_code }}</h2>
                    <div class="small text-muted">
                        @if ($invoice->session_code) Session {{ $invoice->session_code }} · {{ $invoice->computer_code }} · {{ PlanType::short($invoice->plan_type) }} @endif
                    </div>
                </div>
                <span class="badge fs-6 text-bg-{{ $colors[$invoice->status] }}">{{ $invoice->status }}</span>
            </div>

            <dl class="row small mb-3">
                <dt class="col-4 text-muted fw-normal">Customer</dt>
                <dd class="col-8">{{ $invoice->full_name ? $invoice->full_name.' ('.$invoice->customer_code.')' : ($invoice->guest_name.' (walk-in guest)') }}</dd>
                @if ($invoice->started_at)
                    <dt class="col-4 text-muted fw-normal">Time</dt>
                    <dd class="col-8">{{ substr($invoice->started_at, 0, 16) }} → {{ $invoice->ended_at ? substr($invoice->ended_at, 11, 5) : 'still playing' }}
                        @if ($invoice->billed_minutes) · billed {{ $invoice->billed_minutes }} min @endif</dd>
                @endif
            </dl>

            <table class="table adm-table mb-0">
                <tbody>
                    <tr><td>Play time</td><td class="text-end">{{ number_format($invoice->play_amount) }}</td></tr>
                    <tr><td>Food &amp; drinks</td><td class="text-end">{{ number_format($invoice->product_amount) }}</td></tr>
                    <tr><td>Discount</td><td class="text-end">−{{ number_format($invoice->discount_amount) }}</td></tr>
                    <tr class="fw-bold fs-5"><td>Total</td><td class="text-end">{{ number_format($invoice->total_amount) }}</td></tr>
                    <tr><td>Paid</td><td class="text-end text-success">{{ number_format($invoice->paid_amount) }}</td></tr>
                    <tr class="fw-bold"><td>Remaining</td><td class="text-end {{ $remaining > 0 ? 'text-warning' : '' }}">{{ number_format($remaining) }} VND</td></tr>
                </tbody>
            </table>
            @if ($invoice->status === 'Open')
                <p class="small text-muted mt-3 mb-0">The session is still running. End it on the Sessions page to finalize this invoice.</p>
            @endif
        </div>
    </div>

    <div class="col-lg-5">
        @if ($invoice->status === 'Unpaid')
            <div class="adm-card p-3 mb-3">
                @if ($invoice->promotion_code)
                    <div class="small"><i class="bi bi-megaphone"></i> Promotion <span class="font-monospace fw-semibold">{{ $invoice->promotion_code }}</span> applied.</div>
                @else
                    <form class="d-flex gap-2" method="post" action="{{ route('admin.invoices.promo', $invoice->id) }}">
                        @csrf
                        <input class="form-control form-control-sm text-uppercase @error('promo_code') is-invalid @enderror" name="promo_code" placeholder="Promotion code" maxlength="30" required>
                        <button class="btn btn-sm btn-outline-warning text-nowrap">Apply code</button>
                    </form>
                    @error('promo_code') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                @endif
            </div>
        @endif
        @if ($invoice->status === 'Unpaid' && (auth()->user()->hasPermission('payment.cash') || auth()->user()->hasPermission('payment.wallet')))
            <div class="adm-card p-4 mb-3">
                <h3 class="h5">Collect payment</h3>
                @if ($errors->any() && ! $errors->has('promo_code'))<div class="alert alert-danger small">{{ $errors->first() }}</div>@endif
                <form method="post" action="{{ route('admin.invoices.pay', $invoice->id) }}">
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
                    <div class="d-flex gap-3 mb-3">
                        @can('payment.cash')
                            <label><input class="form-check-input" type="radio" name="method" value="Cash" @checked(old('method', 'Cash') === 'Cash')> Cash</label>
                        @endcan
                        @if ($invoice->customer_id)
                            @can('payment.wallet')
                                <label><input class="form-check-input" type="radio" name="method" value="Wallet" @checked(old('method') === 'Wallet')> Wallet <span class="text-muted small">({{ number_format($invoice->wallet_balance) }})</span></label>
                            @endcan
                        @endif
                    </div>
                    <label class="form-label small" for="amount">Amount (VND)</label>
                    <input class="form-control form-control-lg mb-2" type="number" id="amount" name="amount" min="1" max="{{ $remaining }}" value="{{ old('amount', $remaining) }}" required>
                    @if ($invoice->customer_id)
                        <input class="form-control mb-2" name="pin" inputmode="numeric" maxlength="6" placeholder="Wallet PIN (only for wallet)" autocomplete="off">
                    @endif
                    <button class="btn btn-success w-100" onclick="this.disabled=true; this.form.submit();"><i class="bi bi-cash-coin"></i> Receive payment</button>
                </form>
            </div>
        @endif

        @if ($invoice->status === 'Unpaid' && (int) $invoice->paid_amount === 0)
            @can('wallet.adjust')
                <div class="adm-card p-3 mb-3">
                    <button class="btn btn-sm btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#cancelBox"><i class="bi bi-x-circle"></i> Cancel this invoice</button>
                    <form class="collapse mt-2" id="cancelBox" method="post" action="{{ route('admin.invoices.cancel', $invoice->id) }}" onsubmit="return confirm('Cancel this invoice? The money will not be collected.');">
                        @csrf
                        <input class="form-control form-control-sm mb-2 @error('reason') is-invalid @enderror" name="reason" placeholder="Reason (required), e.g. guest left without paying" minlength="5" maxlength="255" required>
                        @error('reason') <div class="invalid-feedback mb-2">{{ $message }}</div> @enderror
                        <button class="btn btn-sm btn-danger">Confirm cancel</button>
                    </form>
                    <div class="small text-muted mt-1">Manager only. Possible only while nothing has been paid.</div>
                </div>
            @endcan
        @endif

        <div class="adm-card p-4">
            <h3 class="h6">Payments</h3>
            @forelse ($payments as $p)
                <div class="d-flex justify-content-between border-bottom border-secondary-subtle py-2 small">
                    <div>
                        <div class="fw-semibold">{{ $p->payment_code }} · {{ $p->method }}</div>
                        <div class="text-muted">{{ $p->purpose === 'ComboPrepaid' ? 'Combo prepayment' : 'Invoice payment' }} · {{ substr($p->paid_at, 0, 16) }} · {{ $p->received_by_email }}</div>
                    </div>
                    <div class="fw-semibold text-success">{{ number_format($p->amount) }}</div>
                </div>
            @empty
                <div class="text-muted small">No payments yet.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
