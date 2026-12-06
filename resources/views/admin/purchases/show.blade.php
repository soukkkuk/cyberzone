@extends('layouts.admin')
@section('title', 'Receipt '.$r->receipt_code)

@php $colors = ['Draft' => 'secondary', 'Ordered' => 'info', 'Confirmed' => 'success', 'Cancelled' => 'dark']; @endphp

@section('content')
<a class="small text-muted text-decoration-none" href="{{ route('admin.purchases') }}"><i class="bi bi-arrow-left"></i> Purchase receipts</a>
@if ($errors->any())<div class="alert alert-danger mt-2">{{ $errors->first() }}</div>@endif

<div class="row g-3 mt-1">
    <div class="col-lg-8">
        <div class="adm-card p-4">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div>
                    <h2 class="h4 mb-0">{{ $r->receipt_code }} · {{ $r->supplier }}</h2>
                    <div class="small text-muted">
                        Created {{ substr($r->created_at, 0, 16) }}
                        @if ($r->ordered_at) · ordered {{ substr($r->ordered_at, 0, 16) }} by {{ $r->ordered_email }}, expected {{ $r->expected_date }} @endif
                        @if ($r->confirmed_at) · received {{ substr($r->confirmed_at, 0, 16) }} by {{ $r->confirmed_email }} @endif
                    </div>
                    @if ($r->note)<div class="small text-warning">{{ $r->note }}</div>@endif
                </div>
                <span class="badge fs-6 text-bg-{{ $colors[$r->status] }}">{{ $r->status }}</span>
            </div>

            <table class="table adm-table align-middle">
                <thead><tr><th>SKU</th><th>Product</th><th class="text-end">Qty</th><th class="text-end">Unit cost</th><th class="text-end">Line</th><th class="text-end">Stock now</th>@if ($r->status === 'Draft')<th></th>@endif</tr></thead>
                <tbody>
                    @forelse ($lines as $l)
                        <tr>
                            <td>{{ $l->sku }}</td><td>{{ $l->name }}</td>
                            <td class="text-end">{{ $l->quantity }} {{ $l->unit }}</td>
                            <td class="text-end">{{ number_format($l->unit_cost) }}</td>
                            <td class="text-end">{{ number_format($l->quantity * $l->unit_cost) }}</td>
                            <td class="text-end text-muted">{{ $l->stock_qty }}</td>
                            @if ($r->status === 'Draft')
                                <td class="text-end">
                                    <form method="post" action="{{ route('admin.purchases.line', $r->id) }}">
                                        @csrf
                                        <input type="hidden" name="product_id" value="{{ $l->product_id }}">
                                        <input type="hidden" name="quantity" value="0"><input type="hidden" name="unit_cost" value="0">
                                        <button class="btn btn-sm btn-outline-danger"><i class="bi bi-x"></i></button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted">No products yet.</td></tr>
                    @endforelse
                    <tr class="fw-bold"><td colspan="4">Total</td><td class="text-end">{{ number_format($r->total_cost) }} VND</td><td colspan="2"></td></tr>
                </tbody>
            </table>

            @if ($r->status === 'Draft')
                <form method="post" action="{{ route('admin.purchases.line', $r->id) }}" class="row g-2 align-items-end" id="lineForm">
                    @csrf
                    <div class="col-md-6">
                        <label class="form-label small">Product</label>
                        <select class="form-select" name="product_id" id="lineProduct">
                            @foreach ($products as $p)
                                <option value="{{ $p->id }}" data-cost="{{ $p->cost_price }}">{{ $p->sku }} · {{ $p->name }}{{ $p->supplier_id == $r->supplier_id ? '' : ' (other supplier)' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2"><label class="form-label small">Qty</label><input class="form-control" type="number" name="quantity" min="1" value="10" required></div>
                    <div class="col-md-2"><label class="form-label small">Unit cost</label><input class="form-control" type="number" name="unit_cost" id="lineCost" min="0" required></div>
                    <div class="col-md-2"><button class="btn btn-outline-success w-100">Add / update</button></div>
                </form>
            @endif
        </div>
    </div>

    <div class="col-lg-4">
        <div class="adm-card p-4">
            <h3 class="h6">Next step</h3>
            @if ($r->status === 'Draft')
                <form method="post" action="{{ route('admin.purchases.order', $r->id) }}" class="mb-3">
                    @csrf
                    <label class="form-label small" for="expected_date">Sent to supplier · expected delivery</label>
                    <div class="d-flex gap-2">
                        <input class="form-control" type="date" id="expected_date" name="expected_date" min="{{ today()->toDateString() }}" value="{{ today()->addDays(2)->toDateString() }}" required>
                        <button class="btn btn-info text-nowrap">Mark ordered</button>
                    </div>
                    <div class="form-text">Ordered receipts count as incoming stock in planning. Stock does not change yet.</div>
                </form>
            @endif
            @if (in_array($r->status, ['Draft', 'Ordered']))
                @can('purchase.confirm')
                    <form method="post" action="{{ route('admin.purchases.confirm', $r->id) }}" class="mb-3" onsubmit="return confirm('Confirm that all goods on this receipt have arrived?');">
                        @csrf
                        <button class="btn btn-success w-100"><i class="bi bi-box-seam"></i> Goods received · add to stock</button>
                    </form>
                @else
                    <p class="small text-muted">A manager confirms the receipt when the goods arrive.</p>
                @endcan
                <form method="post" action="{{ route('admin.purchases.cancel', $r->id) }}">
                    @csrf
                    <div class="input-group input-group-sm">
                        <input class="form-control" name="reason" placeholder="Reason to cancel" required maxlength="200">
                        <button class="btn btn-outline-danger">Cancel receipt</button>
                    </div>
                </form>
            @else
                <p class="small text-muted mb-0">This receipt is {{ strtolower($r->status) }} and can no longer change.</p>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    // Điền sẵn giá vốn hiện tại của sản phẩm được chọn
    (function () {
        const sel = document.getElementById('lineProduct');
        if (!sel) return;
        const fill = function () { document.getElementById('lineCost').value = sel.selectedOptions[0].dataset.cost; };
        sel.addEventListener('change', fill);
        fill();
    })();
</script>
@endpush
