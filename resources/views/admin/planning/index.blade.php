@extends('layouts.admin')
@section('title', 'Replenishment planning')

@section('content')
<div class="adm-card p-3 mb-3">
    <div class="row g-3 align-items-center">
        <div class="col-lg-8">
            <div class="fw-semibold mb-1">Order quantity = MAX(0, Forecast + Minimum stock − Available − Incoming)</div>
            <div class="small text-muted">
                <strong>Forecast</strong> for next week = units used in the last 28 days ({{ $window['from']->format('d/m') }}–{{ $window['to']->copy()->subDay()->format('d/m') }}) ÷ 4, rounded up,
                including components consumed by combos (BOM).
                <strong>Available</strong> = stock − units promised to orders not delivered yet.
                <strong>Incoming</strong> = receipts already ordered from suppliers.
            </div>
        </div>
        <div class="col-lg-4 text-lg-end">
            <div class="small text-muted">Products to reorder</div>
            <div class="adm-kpi">{{ $totals['lines'] }} <span class="fs-6 text-muted">· ≈ {{ number_format($totals['cost']) }} VND</span></div>
        </div>
    </div>
</div>

@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

<form method="post" action="{{ route('admin.planning.drafts') }}">
    @csrf
    <div class="adm-card">
        <div class="table-responsive">
            <table class="table adm-table align-middle">
                <thead>
                    <tr>
                        <th></th><th>Product</th>
                        <th class="text-end" title="Units used in 28 days (of which through combos)">Used 28 d</th>
                        <th class="text-end">Forecast</th><th class="text-end">Min</th>
                        <th class="text-end">Stock</th><th class="text-end">Promised</th><th class="text-end">Available</th><th class="text-end">Incoming</th>
                        <th class="text-end">Suggested</th><th style="width:7rem">Order qty</th><th style="min-width:12rem">Supplier</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($plan as $p)
                        <tr class="{{ $p->suggested > 0 ? '' : 'opacity-75' }}">
                            <td>@can('purchase.create')<input class="form-check-input" type="checkbox" name="lines[{{ $p->id }}][include]" value="1" @checked($p->suggested > 0)>@endcan</td>
                            <td><span class="fw-semibold">{{ $p->sku }}</span> <span class="small text-muted">{{ $p->name }}</span></td>
                            <td class="text-end">{{ $p->used_28 }} @if ($p->via_combo_28)<span class="small text-info">({{ $p->via_combo_28 }} combo)</span>@endif</td>
                            <td class="text-end">{{ $p->forecast }}</td>
                            <td class="text-end text-muted">{{ $p->reorder_level }}</td>
                            <td class="text-end">{{ $p->stock_qty }}</td>
                            <td class="text-end text-muted">{{ $p->committed ?: '—' }}</td>
                            <td class="text-end {{ $p->available < $p->reorder_level ? 'text-warning fw-semibold' : '' }}">{{ $p->available }}</td>
                            <td class="text-end">{{ $p->incoming ?: '—' }}</td>
                            <td class="text-end fw-bold {{ $p->suggested > 0 ? 'text-info' : 'text-muted' }}">{{ $p->suggested }}</td>
                            <td><input class="form-control form-control-sm" type="number" min="0" name="lines[{{ $p->id }}][qty]" value="{{ $p->suggested }}"></td>
                            <td>
                                <select class="form-select form-select-sm" name="lines[{{ $p->id }}][supplier_id]">
                                    @foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected($s->id == $p->supplier_id)>{{ $s->name }}</option>@endforeach
                                </select>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @can('purchase.create')
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
            <span class="small text-muted">One draft receipt is created per supplier. Drafts do not change stock; confirm them when the goods arrive.</span>
            <button class="btn btn-success" onclick="return confirm('Create draft purchase receipts for the ticked products?');"><i class="bi bi-file-earmark-plus"></i> Create draft purchase receipts</button>
        </div>
    @endcan
</form>

@if ($drafts->isNotEmpty())
    <h2 class="h6 text-muted text-uppercase mt-4">Open receipts (draft or ordered)</h2>
    <div class="adm-card p-3">
        @foreach ($drafts as $d)
            <div class="d-flex justify-content-between small border-bottom border-secondary-subtle py-1">
                <span>
                    @can('purchase.create')<a href="{{ route('admin.purchases.show', $d->id) }}">{{ $d->receipt_code }}</a>@else {{ $d->receipt_code }} @endcan
                    · {{ $d->supplier }} · <span class="badge text-bg-{{ $d->status === 'Ordered' ? 'info' : 'secondary' }}">{{ $d->status }}</span>
                    @if ($d->expected_date) expected {{ $d->expected_date }} @endif
                </span>
                <span>{{ number_format($d->total_cost) }}</span>
            </div>
        @endforeach
    </div>
@endif
@endsection
