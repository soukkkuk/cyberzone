@extends('layouts.admin')
@section('title', 'Staff permissions')

@section('content')
<p class="small text-muted">Every staff member has the default counter permissions. Tick extra permissions for one person (only the {{ $grantable->count() }} grantable ones).</p>
@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

<div class="row g-3">
    @foreach ($staff as $s)
        <div class="col-lg-6 col-xxl-4">
            <form class="adm-card p-3 h-100" method="post" action="{{ route('admin.staff-permissions.update', $s->id) }}">
                @csrf
                <div class="d-flex justify-content-between">
                    <div><span class="fw-semibold">{{ $s->full_name ?? $s->email }}</span> <span class="small text-muted">{{ $s->employee_code }}</span><div class="small text-muted">{{ $s->email }}</div></div>
                    @if ($s->status !== 'Active')<span class="badge text-bg-danger align-self-start">Locked</span>@endif
                </div>
                <div class="row row-cols-1 g-1 my-2">
                    @foreach ($grantable as $p)
                        <label class="small"><input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $p->id }}" @checked(in_array($p->id, $granted[$s->id] ?? []))>
                            <span class="font-monospace">{{ $p->code }}</span> <span class="text-muted">{{ $p->name }}</span></label>
                    @endforeach
                </div>
                <button class="btn btn-sm btn-success">Save</button>
            </form>
        </div>
    @endforeach
</div>
@endsection
