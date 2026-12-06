@extends('layouts.admin')
@section('title', 'Accounts')

@section('content')
@if (session('temp_password'))
    <div class="alert alert-warning">
        <i class="bi bi-key"></i> Temporary password for <strong>{{ session('temp_for') }}</strong>:
        <span class="font-monospace fs-5 fw-bold px-2">{{ session('temp_password') }}</span>
        <div class="small">Shown only once. The user should change it after logging in.</div>
    </div>
@endif
@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

<div class="row g-3">
    <div class="col-xl-9">
        <div class="d-flex flex-wrap gap-2 mb-2">
            <a class="btn btn-sm {{ $role ? 'btn-outline-secondary' : 'btn-secondary' }}" href="{{ route('admin.accounts') }}">All</a>
            @foreach ($roles as $r)
                <a class="btn btn-sm {{ $role === $r->code ? 'btn-secondary' : 'btn-outline-secondary' }}" href="{{ route('admin.accounts', ['role' => $r->code]) }}">{{ $r->name }}</a>
            @endforeach
            <form class="ms-auto d-flex gap-2" method="get">
                <input type="hidden" name="role" value="{{ $role }}">
                <input class="form-control form-control-sm" name="q" value="{{ request('q') }}" placeholder="Search email">
            </form>
        </div>
        <div class="adm-card">
            <div class="table-responsive">
                <table class="table adm-table align-middle">
                    <thead><tr><th>Email</th><th>Role</th><th>Person</th><th>Last login</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($users as $u)
                            <tr>
                                <td>{{ $u->email }}</td>
                                <td><span class="badge text-bg-dark border">{{ $u->role }}</span></td>
                                <td class="small">{{ $u->person ?? '—' }} <span class="text-muted">{{ $u->employee_code ?? $u->customer_code }}</span></td>
                                <td class="small">{{ $u->last_login_at ? substr($u->last_login_at, 0, 16) : 'never' }}</td>
                                <td><span class="badge text-bg-{{ $u->status === 'Active' ? 'success' : 'danger' }}">{{ $u->status }}</span></td>
                                <td class="text-end text-nowrap">
                                    @can('account.update')
                                        <form class="d-inline" method="post" action="{{ route('admin.accounts.reset', $u->id) }}" onsubmit="return confirm('Reset the password of {{ $u->email }}?');">
                                            @csrf<button class="btn btn-sm btn-outline-light">Reset password</button>
                                        </form>
                                    @endcan
                                    @can('account.lock')
                                        @if ($u->id !== auth()->id())
                                            <form class="d-inline" method="post" action="{{ route('admin.accounts.lock', $u->id) }}" onsubmit="return confirm('{{ $u->status === 'Active' ? 'Lock' : 'Unlock' }} {{ $u->email }}?');">
                                                @csrf<button class="btn btn-sm {{ $u->status === 'Active' ? 'btn-outline-danger' : 'btn-outline-success' }}">{{ $u->status === 'Active' ? 'Lock' : 'Unlock' }}</button>
                                            </form>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $users->links('pagination::bootstrap-5') }}</div>
    </div>
    <div class="col-xl-3">
        @can('account.create')
            <form class="adm-card p-3" method="post" action="{{ route('admin.accounts.store') }}">
                @csrf
                <h2 class="h6">New internal account</h2>
                <input class="form-control mb-2" type="email" name="email" placeholder="Email" required value="{{ old('email') }}">
                <select class="form-select mb-2" name="role_code">
                    <option value="STAFF">Staff</option><option value="MANAGER">Manager</option><option value="ADMIN">Admin</option>
                </select>
                <button class="btn btn-success w-100">Create with temporary password</button>
                <p class="small text-muted mt-2 mb-0">Customer accounts are made on the website or at the counter.</p>
            </form>
        @endcan
    </div>
</div>
@endsection
