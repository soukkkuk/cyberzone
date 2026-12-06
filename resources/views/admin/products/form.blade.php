@extends('layouts.admin')
@section('title', $product ? 'Edit '.$product->sku : 'Add product')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-8">
        <a class="small text-muted text-decoration-none" href="{{ route('admin.products') }}"><i class="bi bi-arrow-left"></i> Products</a>
        <div class="adm-card p-4 mt-2">
            @if ($product && $product->product_kind === 'Combo')
                <p class="small text-muted">Combo (assembled to order): it has no stock of its own. Selling one removes its components from stock. Can make now: <strong>{{ $makeable }}</strong>.</p>
            @elseif ($product)
                <p class="small text-muted">Stock now: <strong>{{ $product->stock_qty }}</strong>. Stock changes only through purchase receipts, stock issues and orders.</p>
            @endif
            <form method="post" action="{{ $product ? route('admin.products.update', $product->id) : route('admin.products.store') }}">
                @csrf
                <div class="row g-3">
                    @unless ($product)
                        <div class="col-12">
                            <label class="form-label">Kind</label>
                            <div class="d-flex gap-4">
                                <label><input class="form-check-input" type="radio" name="product_kind" value="Stock" @checked(old('product_kind', 'Stock') === 'Stock')> Stock item (bought and kept in stock)</label>
                                <label><input class="form-check-input" type="radio" name="product_kind" value="Combo" @checked(old('product_kind') === 'Combo')> Combo (assembled to order from a recipe / BOM)</label>
                            </div>
                        </div>
                    @endunless
                    <div class="col-md-3">
                        <label class="form-label" for="sku">SKU</label>
                        <input class="form-control @error('sku') is-invalid @enderror" id="sku" name="sku" value="{{ old('sku', $product->sku ?? '') }}" required>
                        @error('sku') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="name">Name</label>
                        <input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $product->name ?? '') }}" required>
                        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="unit">Unit</label>
                        <input class="form-control" id="unit" name="unit" value="{{ old('unit', $product->unit ?? '') }}" placeholder="can, cup, pack" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="category_id">Category</label>
                        <select class="form-select" id="category_id" name="category_id">
                            @foreach ($categories as $c)<option value="{{ $c->id }}" @selected(old('category_id', $product->category_id ?? null) == $c->id)>{{ $c->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="supplier_id">Default supplier</label>
                        <select class="form-select" id="supplier_id" name="supplier_id">
                            <option value="">—</option>
                            @foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(old('supplier_id', $product->supplier_id ?? null) == $s->id)>{{ $s->name }}</option>@endforeach
                        </select>
                    </div>
                    @foreach ([['cost_price', 'Cost price (VND)'], ['sale_price', 'Sale price (VND)'], ['reorder_level', 'Minimum stock (reorder level)']] as [$name, $label])
                        <div class="col-md-4">
                            <label class="form-label" for="{{ $name }}">{{ $label }}</label>
                            <input class="form-control @error($name) is-invalid @enderror" type="number" min="0" id="{{ $name }}" name="{{ $name }}" value="{{ old($name, $product->$name ?? ($name === 'reorder_level' ? 5 : '')) }}" required>
                            @error($name) <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    @endforeach
                    <div class="col-md-4">
                        <label class="form-label" for="status">Status</label>
                        <select class="form-select" id="status" name="status">
                            @foreach (['Active' => 'Active (on the menu)', 'Inactive' => 'Inactive (hidden)'] as $v => $l)<option value="{{ $v }}" @selected(old('status', $product->status ?? 'Active') === $v)>{{ $l }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <button class="btn btn-success mt-4 w-100">{{ $product ? 'Save changes' : 'Add product' }}</button>
            </form>
        </div>

        @if ($product && $product->product_kind === 'Combo')
            <div class="adm-card p-4 mt-3">
                <h2 class="h6">Recipe (BOM) for one {{ $product->name }}</h2>
                @error('component_id') <div class="alert alert-danger small">{{ $message }}</div> @enderror
                <table class="table adm-table table-sm align-middle">
                    <thead><tr><th>Component</th><th class="text-end">Qty per combo</th><th class="text-end">Cost</th><th class="text-end">Sold alone</th><th class="text-end">Stock</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($components as $c)
                            <tr>
                                <td>{{ $c->sku }} · {{ $c->name }}</td>
                                <td class="text-end">{{ $c->quantity }}</td>
                                <td class="text-end">{{ number_format($c->cost_price * $c->quantity) }}</td>
                                <td class="text-end">{{ number_format($c->sale_price * $c->quantity) }}</td>
                                <td class="text-end">{{ $c->stock_qty }}</td>
                                <td class="text-end">
                                    <form method="post" action="{{ route('admin.products.component', $product->id) }}">
                                        @csrf
                                        <input type="hidden" name="component_id" value="{{ $c->id }}"><input type="hidden" name="quantity" value="0">
                                        <button class="btn btn-sm btn-outline-danger"><i class="bi bi-x"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-muted text-center">No components yet. The combo cannot be sold until it has a recipe.</td></tr>
                        @endforelse
                        <tr class="fw-semibold">
                            <td colspan="2">Total</td>
                            <td class="text-end">{{ number_format($components->sum(fn ($c) => $c->cost_price * $c->quantity)) }}</td>
                            <td class="text-end">{{ number_format($components->sum(fn ($c) => $c->sale_price * $c->quantity)) }}</td>
                            <td colspan="2" class="small text-muted">combo price {{ number_format($product->sale_price) }}</td>
                        </tr>
                    </tbody>
                </table>
                <form method="post" action="{{ route('admin.products.component', $product->id) }}" class="d-flex gap-2">
                    @csrf
                    <select class="form-select" name="component_id">
                        @foreach ($stockItems as $s)<option value="{{ $s->id }}">{{ $s->sku }} · {{ $s->name }}</option>@endforeach
                    </select>
                    <input class="form-control" style="max-width:6rem" type="number" name="quantity" min="1" max="20" value="1" required>
                    <button class="btn btn-outline-success text-nowrap">Add / update</button>
                </form>
            </div>
        @endif
    </div>
</div>
@endsection
