@extends('layouts.admin')
@section('title', 'Audit log')

@section('content')
<form class="d-flex flex-wrap gap-2 mb-3" method="get">
    <select class="form-select" name="action" style="max-width:16rem">
        <option value="">All actions</option>
        @foreach ($actions as $a)<option @selected(request('action') === $a)>{{ $a }}</option>@endforeach
    </select>
    <input class="form-control" name="user" value="{{ request('user') }}" placeholder="User email" style="max-width:16rem">
    <button class="btn btn-outline-secondary">Filter</button>
</form>
<div class="adm-card">
    <div class="table-responsive">
        <table class="table adm-table table-sm align-middle">
            <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Object</th><th>Detail</th><th>IP</th></tr></thead>
            <tbody>
                @forelse ($logs as $l)
                    <tr>
                        <td class="small text-nowrap">{{ $l->created_at }}</td>
                        <td class="small">{{ $l->email ?? 'system' }}</td>
                        <td><span class="badge text-bg-dark border font-monospace">{{ $l->action }}</span></td>
                        <td class="small">{{ $l->entity_type }} {{ $l->entity_id ? '#'.$l->entity_id : '' }}</td>
                        <td class="small text-muted">{{ $l->detail }}</td>
                        <td class="small text-muted">{{ $l->ip_address }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">No entries.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $logs->links('pagination::bootstrap-5') }}</div>
@endsection
