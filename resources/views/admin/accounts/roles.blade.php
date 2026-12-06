@extends('layouts.admin')
@section('title', 'Roles & permissions')

@section('content')
<div class="adm-card p-3 mb-3 small">
    <i class="bi bi-info-circle"></i> Read-only. Default permissions of each role are fixed by the business rules
    (Admin = system only, Manager = business, Staff = counter, Customer = self-service).
    A Manager can grant the permissions marked <span class="badge text-bg-info">grantable</span> to individual staff on the <em>Staff permissions</em> page.
</div>

<div class="adm-card">
    <div class="table-responsive">
        <table class="table adm-table table-sm align-middle">
            <thead>
                <tr><th>Permission</th>@foreach ($roles as $r)<th class="text-center">{{ $r->name }}<div class="small text-muted fw-normal">{{ collect($matrix)->filter(fn ($ids) => in_array($r->id, $ids))->count() }}</div></th>@endforeach</tr>
            </thead>
            <tbody>
                @foreach ($permissions as $module => $perms)
                    <tr><td colspan="{{ $roles->count() + 1 }}" class="text-uppercase small text-muted pt-3">{{ $module }}</td></tr>
                    @foreach ($perms as $p)
                        <tr>
                            <td><span class="font-monospace small">{{ $p->code }}</span> <span class="small text-muted">{{ $p->name }}</span>
                                @if ($p->is_staff_grantable)<span class="badge text-bg-info">grantable</span>@endif</td>
                            @foreach ($roles as $r)
                                <td class="text-center">@if (in_array($r->id, $matrix[$p->id] ?? []))<i class="bi bi-check-lg text-success"></i>@endif</td>
                            @endforeach
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
