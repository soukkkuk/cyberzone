@extends('layouts.admin')
@section('title', 'Customers')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form class="d-flex gap-2" method="get">
        <input class="form-control" name="q" value="{{ $term }}" placeholder="Name, phone, code or email" style="min-width:18rem">
        <button class="btn btn-outline-secondary">Search</button>
    </form>
    @can('customer.manage')
        <a class="btn btn-success" href="{{ route('admin.customers.create') }}"><i class="bi bi-person-plus"></i> New member</a>
    @endcan
</div>

<div class="adm-card">
    <div class="table-responsive">
        <table class="table table-hover adm-table align-middle">
            <thead>
                <tr><th>Code</th><th>Name</th><th>Phone</th><th>Email</th><th>Tier</th>
                    @can('wallet.view')<th class="text-end">Wallet</th>@endcan
                    <th></th></tr>
            </thead>
            <tbody>
                @forelse ($customers as $c)
                    <tr>
                        <td class="fw-semibold">{{ $c->customer_code }}</td>
                        <td>{{ $c->full_name }}
                            @if ($c->unpaid)<span class="badge text-bg-warning">Unpaid</span>@endif
                            @if ($c->account_status === 'Locked')<span class="badge text-bg-danger">Locked</span>@endif
                        </td>
                        <td>{{ $c->phone }}</td>
                        <td class="small">{{ $c->email }}</td>
                        <td>{{ $c->tier_name }}</td>
                        @can('wallet.view')<td class="text-end">{{ number_format($c->balance) }}</td>@endcan
                        <td class="text-end"><a class="btn btn-sm btn-outline-light" href="{{ route('admin.customers.show', $c->id) }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">No customers found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $customers->links('pagination::bootstrap-5') }}</div>
@endsection
