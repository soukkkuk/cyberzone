@extends('layouts.admin')
@section('title', 'Products')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form class="d-flex flex-wrap gap-2" method="get">
        <input class="form-control" name="q" value="{{ request('q') }}" placeholder="Name or SKU">
        <select class="form-select" name="category">
            <option value="">All categories</option>
            @foreach ($categories as $c)<option value="{{ $c->id }}" @selected(request('category') == $c->id)>{{ $c->name }}</option>@endforeach
        </select>
        <button class="btn btn-outline-secondary">Filter</button>
        <a class="btn {{ request('low') ? 'btn-warning' : 'btn-outline-warning' }}" href="{{ route('admin.products', request('low') ? [] : ['low' => 1]) }}">
            Low stock <span class="badge text-bg-dark">{{ $lowCount }}</span>
        </a>
    </form>
    <div class="d-flex gap-2">
        @can('category.manage')<a class="btn btn-outline-secondary" href="{{ route('admin.categories') }}">Categories</a>@endcan
        @can('supplier.manage')<a class="btn btn-outline-secondary" href="{{ route('admin.suppliers') }}">Suppliers</a>@endcan
        @can('product.manage')<a class="btn btn-success" href="{{ route('admin.products.create') }}"><i class="bi bi-plus-lg"></i> Add product</a>@endcan
    </div>
</div>

<div class="adm-card">
    <div class="table-responsive">
        <table class="table table-hover adm-table align-middle">
            <thead><tr><th>SKU</th><th>Name</th><th>Category</th><th>Supplier</th><th class="text-end">Cost</th><th class="text-end">Price</th><th class="text-end">Stock</th><th class="text-end">Min</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse ($products as $p)
                    <tr class="{{ $p->status === 'Inactive' ? 'opacity-50' : '' }}">
                        <td class="fw-semibold">{{ $p->sku }}</td>
                        <td>{{ $p->name }} <span class="small text-muted">/ {{ $p->unit }}</span>
                            @if ($p->product_kind === 'Combo')<span class="badge text-bg-info">Combo · BOM</span>@endif</td>
                        <td>{{ $p->category }}</td>
                        <td class="small">{{ $p->supplier ?? '—' }}</td>
                        <td class="text-end">{{ number_format($p->cost_price) }}</td>
                        <td class="text-end">{{ number_format($p->sale_price) }}</td>
                        @if ($p->product_kind === 'Combo')
                            <td class="text-end small text-info" title="Assembled to order from its components">can make {{ $makeable[$p->id] ?? 0 }}</td>
                        @else
                            <td class="text-end fw-semibold {{ $p->stock_qty < $p->reorder_level ? 'text-warning' : '' }}">
                                {{ $p->stock_qty }} @if ($p->stock_qty < $p->reorder_level)<i class="bi bi-exclamation-triangle" title="Below minimum"></i>@endif
                            </td>
                        @endif
                        <td class="text-end text-muted">{{ $p->reorder_level }}</td>
                        <td><span class="badge text-bg-{{ $p->status === 'Active' ? 'success' : 'secondary' }}">{{ $p->status }}</span></td>
                        <td class="text-end text-nowrap">
                            @if ($p->product_kind === 'Stock')
                                @can('stock.view')<a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.stock', ['product' => $p->id]) }}">Ledger</a>@endcan
                            @endif
                            @can('product.manage')<a class="btn btn-sm btn-outline-light" href="{{ route('admin.products.edit', $p->id) }}">Edit</a>@endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center text-muted py-4">No products.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
