@extends('layouts.admin')
@section('title', 'Stock & ledger')

@php $refLabels = ['PurchaseReceipt' => 'Purchase', 'StockIssue' => 'Stock issue', 'Order' => 'Sale', 'Manual' => 'Opening / manual']; @endphp

@section('content')
@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

<div class="row g-3">
    <div class="col-xl-4">
        <div class="adm-card p-3 mb-3">
            <h2 class="h6">Stock on hand</h2>
            <div class="table-responsive" style="max-height:24rem">
                <table class="table adm-table table-sm align-middle">
                    <tbody>
                        @foreach ($products as $p)
                            <tr class="{{ $p->id === $productId ? 'table-active' : '' }}">
                                <td><a class="text-decoration-none" href="{{ route('admin.stock', ['product' => $p->id]) }}">{{ $p->sku }}</a> <span class="small text-muted">{{ $p->name }}</span></td>
                                <td class="text-end fw-semibold {{ $p->stock_qty < $p->reorder_level ? 'text-warning' : '' }}">{{ $p->stock_qty }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @can('stock.issue')
            <div class="adm-card p-3">
                <h2 class="h6">Stock issue (damaged, expired, internal use)</h2>
                <form method="post" action="{{ route('admin.stock.issue') }}">
                    @csrf
                    <select class="form-select form-select-sm mb-2" name="reason">
                        @foreach (['Damaged', 'Expired', 'Internal', 'Other'] as $reason)<option @selected(old('reason') === $reason)>{{ $reason }}</option>@endforeach
                    </select>
                    <input class="form-control form-control-sm mb-2" name="note" maxlength="255" placeholder="Note (required for Other)" value="{{ old('note') }}">
                    <div style="max-height:14rem; overflow:auto" class="mb-2">
                        @foreach ($products as $p)
                            <div class="d-flex justify-content-between align-items-center small py-1">
                                <span>{{ $p->sku }} · {{ $p->name }} <span class="text-muted">({{ $p->stock_qty }})</span></span>
                                <input class="form-control form-control-sm text-center" style="width:4.5rem" type="number" min="0" max="{{ $p->stock_qty }}" name="qty[{{ $p->id }}]" value="0">
                            </div>
                        @endforeach
                    </div>
                    <button class="btn btn-sm btn-warning w-100" onclick="return confirm('Remove these items from stock?');">Save stock issue</button>
                </form>
            </div>
        @endcan
    </div>

    <div class="col-xl-8">
        <div class="adm-card p-3 mb-3">
            <div class="d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0">Stock ledger @if ($productId)<span class="text-muted">· {{ $products->firstWhere('id', $productId)?->name }}</span> <a class="small" href="{{ route('admin.stock') }}">show all</a>@endif</h2>
                <span class="small text-muted">Closing = opening + import − export</span>
            </div>
            <div class="table-responsive mt-2">
                <table class="table adm-table table-sm align-middle">
                    <thead><tr><th>Time</th><th>Product</th><th>Source</th><th>Note</th><th>By</th><th class="text-end">Change</th><th class="text-end">After</th></tr></thead>
                    <tbody>
                        @foreach ($ledger as $t)
                            <tr>
                                <td class="small text-nowrap">{{ substr($t->created_at, 0, 16) }}</td>
                                <td class="small">{{ $t->sku }}</td>
                                <td class="small">{{ $refLabels[$t->ref_type] ?? $t->ref_type }}</td>
                                <td class="small text-muted">{{ $t->note }}</td>
                                <td class="small">{{ $t->by_email }}</td>
                                <td class="text-end {{ $t->quantity_change > 0 ? 'text-success' : 'text-danger' }}">{{ $t->quantity_change > 0 ? '+' : '' }}{{ $t->quantity_change }}</td>
                                <td class="text-end">{{ $t->qty_after }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $ledger->links('pagination::bootstrap-5') }}
        </div>

        <div class="adm-card p-3">
            <h2 class="h6">Recent stock issues</h2>
            @forelse ($issues as $i)
                <div class="small border-bottom border-secondary-subtle py-1">{{ $i->issue_code }} · {{ $i->reason }} · {{ substr($i->created_at, 0, 16) }} · {{ $i->by_email }} <span class="text-muted">{{ $i->note }}</span></div>
            @empty
                <div class="small text-muted">None.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
