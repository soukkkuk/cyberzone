@extends('layouts.admin')
@section('title', 'Purchase receipts')

@php $colors = ['Draft' => 'secondary', 'Ordered' => 'info', 'Confirmed' => 'success', 'Cancelled' => 'dark']; @endphp

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <ul class="nav nav-pills">
        <li class="nav-item"><a class="nav-link @if (! $status) active @endif" href="{{ route('admin.purchases') }}">All</a></li>
        @foreach ($colors as $s => $c)
            <li class="nav-item"><a class="nav-link @if ($status === $s) active @endif" href="{{ route('admin.purchases', ['status' => $s]) }}">{{ $s }} <span class="badge text-bg-{{ $c }}">{{ $counts[$s] ?? 0 }}</span></a></li>
        @endforeach
    </ul>
    <form class="d-flex gap-2" method="post" action="{{ route('admin.purchases.store') }}">
        @csrf
        <select class="form-select" name="supplier_id" required>
            @foreach ($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
        </select>
        <button class="btn btn-success text-nowrap"><i class="bi bi-plus-lg"></i> New receipt</button>
    </form>
</div>

<div class="adm-card">
    <div class="table-responsive">
        <table class="table table-hover adm-table align-middle">
            <thead><tr><th>Code</th><th>Supplier</th><th>Status</th><th>Expected</th><th>Created</th><th class="text-end">Total cost</th><th></th></tr></thead>
            <tbody>
                @forelse ($receipts as $r)
                    <tr>
                        <td class="fw-semibold">{{ $r->receipt_code }}</td>
                        <td>{{ $r->supplier }}</td>
                        <td><span class="badge text-bg-{{ $colors[$r->status] }}">{{ $r->status }}</span></td>
                        <td>{{ $r->expected_date ?? '—' }}</td>
                        <td class="small">{{ substr($r->created_at, 0, 16) }} · {{ $r->created_email }}</td>
                        <td class="text-end">{{ number_format($r->total_cost) }}</td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-light" href="{{ route('admin.purchases.show', $r->id) }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">No receipts.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $receipts->links('pagination::bootstrap-5') }}</div>
@endsection
