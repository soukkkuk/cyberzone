@extends('layouts.admin')
@section('title', $c->customer_code.' · '.$c->full_name)

@php
    $types = ['TopUpOnline' => 'Online top-up', 'TopUpCash' => 'Cash top-up', 'Payment' => 'Payment', 'Refund' => 'Refund',
              'AdjustmentIn' => 'Adjustment (+)', 'AdjustmentOut' => 'Adjustment (−)'];
    $colors = ['Open' => 'info', 'Unpaid' => 'warning', 'Paid' => 'success', 'Cancelled' => 'secondary'];
@endphp

@section('content')
<a class="small text-muted text-decoration-none" href="{{ route('admin.customers') }}"><i class="bi bi-arrow-left"></i> Customers</a>

@if (session('temp_password'))
    <div class="alert alert-warning mt-2">
        <i class="bi bi-key"></i> Temporary password for <strong>{{ $c->email }}</strong>:
        <span class="font-monospace fs-5 fw-bold px-2">{{ session('temp_password') }}</span>
        <div class="small">Shown only once. Give it to the customer now.</div>
    </div>
@endif

<div class="row g-3 mt-1">
    <div class="col-lg-5">
        <div class="adm-card p-4 mb-3">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <h2 class="h4 mb-0">{{ $c->full_name }}</h2>
                    <div class="small text-muted">{{ $c->customer_code }} · {{ $c->phone }} · {{ $c->email }}</div>
                </div>
                <span class="badge text-bg-primary">{{ $c->tier_name }} {{ $c->discount_percent }}%</span>
            </div>
            <div class="small text-muted mt-2">
                Registered {{ substr($c->registered_at, 0, 10) }} · total topped up {{ number_format($c->total_topup) }} VND
                @if ($nextTier) · {{ number_format($nextTier->remaining) }} more to {{ $nextTier->name }} @endif
                · <i class="bi bi-star-fill text-warning"></i> {{ number_format($c->points) }} points
                · PIN {{ $c->pin_hash ? 'set' : 'not set' }}
                @if ($c->pin_locked_until && now()->lt($c->pin_locked_until)) <span class="text-danger">(locked)</span> @endif
            </div>

            @can('customer.manage')
                <button class="btn btn-sm btn-outline-light mt-3" data-bs-toggle="collapse" data-bs-target="#editBox">Edit</button>
                <form class="collapse mt-3" id="editBox" method="post" action="{{ route('admin.customers.update', $c->id) }}">
                    @csrf
                    <input class="form-control mb-2" name="full_name" value="{{ old('full_name', $c->full_name) }}" required maxlength="100">
                    <input class="form-control mb-2 @error('phone') is-invalid @enderror" name="phone" value="{{ old('phone', $c->phone) }}" required>
                    @error('phone') <div class="invalid-feedback mb-2">{{ $message }}</div> @enderror
                    <input class="form-control mb-2" name="note" value="{{ old('note', $c->note) }}" maxlength="255" placeholder="Note">
                    <button class="btn btn-sm btn-success">Save</button>
                </form>
            @endcan
        </div>

        @can('wallet.topup_cash')
            <div class="adm-card p-4 mb-3">
                <h3 class="h6">Cash top-up</h3>
                <form method="post" action="{{ route('admin.customers.topup', $c->id) }}" class="d-flex gap-2">
                    @csrf
                    <input class="form-control @error('amount') is-invalid @enderror" type="number" name="amount" min="{{ $topupMin }}" max="{{ $topupMax }}" step="1000" placeholder="Amount received (VND)" required>
                    <button class="btn btn-success text-nowrap" onclick="return confirm('Confirm you received this cash?');">Top up</button>
                </form>
                @error('amount') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
            </div>
        @endcan

        @can('wallet.adjust')
            <div class="adm-card p-4">
                <h3 class="h6">Adjust wallet <span class="small text-muted fw-normal">(Manager only, reason required)</span></h3>
                <form method="post" action="{{ route('admin.customers.adjust', $c->id) }}">
                    @csrf
                    <div class="d-flex gap-2 mb-2">
                        <select class="form-select" name="direction" style="max-width:8rem">
                            <option value="In">+ Add</option>
                            <option value="Out">− Deduct</option>
                        </select>
                        <input class="form-control" type="number" name="amount" min="1" placeholder="Amount" required>
                    </div>
                    <input class="form-control mb-2 @error('reason') is-invalid @enderror" name="reason" maxlength="255" placeholder="Reason (saved in history)" required>
                    @error('reason') <div class="invalid-feedback mb-2">{{ $message }}</div> @enderror
                    <button class="btn btn-outline-warning w-100" onclick="return confirm('Save this wallet adjustment?');">Save adjustment</button>
                </form>
            </div>
        @endcan
    </div>

    <div class="col-lg-7">
        @can('wallet.view')
            <div class="adm-card p-4 mb-3">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h3 class="h6 mb-0">Wallet history</h3>
                    <span class="fs-5 fw-bold text-success">{{ number_format($c->balance) }} VND</span>
                </div>
                <div class="table-responsive">
                    <table class="table adm-table table-sm align-middle">
                        <thead><tr><th>Time</th><th>Type</th><th>Note</th><th>By</th><th class="text-end">Amount</th><th class="text-end">After</th></tr></thead>
                        <tbody>
                            @forelse ($transactions as $t)
                                <tr>
                                    <td class="small text-nowrap">{{ substr($t->created_at, 0, 16) }}</td>
                                    <td class="small">{{ $types[$t->txn_type] ?? $t->txn_type }}</td>
                                    <td class="small text-muted">{{ $t->note }}</td>
                                    <td class="small">{{ $t->by_email }}</td>
                                    <td class="text-end {{ $t->amount > 0 ? 'text-success' : 'text-danger' }}">{{ $t->amount > 0 ? '+' : '−' }}{{ number_format(abs($t->amount)) }}</td>
                                    <td class="text-end">{{ number_format($t->balance_after) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-muted text-center">No transactions.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endcan

        <div class="adm-card p-4">
            <h3 class="h6">Recent invoices</h3>
            @forelse ($invoices as $i)
                <div class="d-flex justify-content-between align-items-center border-bottom border-secondary-subtle py-2 small">
                    <span>@can('invoice.view')<a href="{{ route('admin.invoices.show', $i->id) }}">{{ $i->invoice_code }}</a>@else {{ $i->invoice_code }} @endcan · {{ substr($i->created_at, 0, 16) }}</span>
                    <span>{{ number_format($i->total_amount) }} <span class="badge text-bg-{{ $colors[$i->status] }}">{{ $i->status }}</span></span>
                </div>
            @empty
                <div class="small text-muted">No invoices.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
