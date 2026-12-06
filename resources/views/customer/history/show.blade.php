@extends('layouts.customer')
@section('title', 'Invoice '.$invoice->invoice_code)

@php
    use App\Support\PlanType;
    $remaining = $invoice->total_amount - $invoice->paid_amount;
    $colors = ['Open' => 'info', 'Unpaid' => 'warning', 'Paid' => 'success', 'Cancelled' => 'secondary'];
@endphp

@section('content')
<a class="small text-muted text-decoration-none" href="{{ route('my.history') }}"><i class="bi bi-arrow-left"></i> History</a>

<div class="row g-3 mt-1">
    <div class="col-lg-7">
        <div class="cz-card p-4">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div>
                    <h1 class="h4 mb-0">{{ $invoice->invoice_code }}</h1>
                    <div class="small text-muted">
                        @if ($invoice->computer_code)
                            {{ $invoice->computer_code }} · {{ PlanType::short($invoice->plan_type) }} · {{ substr($invoice->started_at, 0, 16) }}
                            @if ($invoice->ended_at) → {{ substr($invoice->ended_at, 11, 5) }} @endif
                        @else
                            Take-away · {{ substr($invoice->created_at, 0, 16) }}
                        @endif
                    </div>
                </div>
                <span class="badge fs-6 text-bg-{{ $colors[$invoice->status] }}">{{ $invoice->status === 'Open' ? 'Playing' : $invoice->status }}</span>
            </div>

            <table class="table cz-table mb-3">
                <tbody>
                    <tr><td>Play time @if ($invoice->billed_minutes)<span class="small text-muted">({{ $invoice->billed_minutes }} min billed)</span>@endif</td><td class="text-end">{{ number_format($invoice->play_amount) }}</td></tr>
                    <tr><td>Food &amp; drinks</td><td class="text-end">{{ number_format($invoice->product_amount) }}</td></tr>
                    <tr><td>Member discount</td><td class="text-end">−{{ number_format($invoice->discount_amount) }}</td></tr>
                    <tr class="fw-bold fs-5"><td>Total</td><td class="text-end">{{ number_format($invoice->total_amount) }} VND</td></tr>
                    <tr><td>Paid</td><td class="text-end cz-accent">{{ number_format($invoice->paid_amount) }}</td></tr>
                </tbody>
            </table>

            @if ($orders->isNotEmpty())
                <h2 class="h6">Food &amp; drinks</h2>
                <ul class="small text-muted mb-0">
                    @foreach ($orders as $o)
                        @foreach ($o->lines as $l)
                            <li>{{ $l->quantity }} × {{ $l->name }} — {{ number_format($l->line_total) }}</li>
                        @endforeach
                    @endforeach
                </ul>
            @endif
        </div>
    </div>

    <div class="col-lg-5">
        @if ($invoice->status === 'Unpaid')
            <div class="cz-card p-3 mb-3">
                @if ($invoice->promotion_code)
                    <div class="small"><i class="bi bi-ticket-perforated cz-accent"></i> Promotion <span class="font-monospace fw-semibold">{{ $invoice->promotion_code }}</span> applied.</div>
                @else
                    <form class="d-flex gap-2" method="post" action="{{ route('my.history.promo', $invoice->id) }}">
                        @csrf
                        <input class="form-control text-uppercase @error('promo_code') is-invalid @enderror" name="promo_code" placeholder="Promotion code" maxlength="30" required>
                        <button class="btn btn-cz-outline text-nowrap">Apply</button>
                    </form>
                    @error('promo_code') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                @endif
            </div>
            <div class="cz-card p-4 mb-3">
                <h2 class="h5">Pay with wallet</h2>
                <p class="small text-muted mb-2">Amount due: <strong class="text-warning">{{ number_format($remaining) }} VND</strong> · Wallet balance: {{ number_format($wallet->balance) }} VND</p>
                @can('self.pay_wallet')
                    @if (! $wallet->pin_hash)
                        <div class="alert alert-warning small mb-0">Set your wallet PIN in <a href="{{ route('my.profile') }}">your profile</a> first, or pay by cash at the counter.</div>
                    @elseif ($wallet->balance < $remaining)
                        <div class="alert alert-warning small mb-0">Not enough balance. <a href="{{ route('my.wallet.topup') }}">Top up</a> or pay at the counter.</div>
                    @else
                        <form method="post" action="{{ route('my.history.pay', $invoice->id) }}">
                            @csrf
                            <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
                            <input class="form-control form-control-lg mb-2 @error('pin') is-invalid @enderror" name="pin" inputmode="numeric" maxlength="6" placeholder="Wallet PIN" autocomplete="off" required>
                            @error('pin') <div class="invalid-feedback mb-2">{{ $message }}</div> @enderror
                            <button class="btn btn-cz w-100" onclick="this.disabled=true; this.form.submit();">Pay {{ number_format($remaining) }} VND</button>
                        </form>
                    @endif
                @endcan
            </div>
        @endif

        <div class="cz-card p-4">
            <h2 class="h6">Payments</h2>
            @forelse ($payments as $p)
                <div class="d-flex justify-content-between small py-1">
                    <span>{{ $p->payment_code }} · {{ $p->method }}{{ $p->purpose === 'ComboPrepaid' ? ' (combo)' : '' }}</span>
                    <span class="cz-accent">{{ number_format($p->amount) }}</span>
                </div>
            @empty
                <div class="small text-muted">No payments yet.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
