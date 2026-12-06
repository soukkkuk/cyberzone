@extends('layouts.admin')
@section('title', $e->employee_code.' · '.$e->full_name)

@php $colors = ['Active' => 'success', 'Expired' => 'secondary', 'Terminated' => 'danger']; @endphp

@section('content')
<a class="small text-muted text-decoration-none" href="{{ route('admin.employees') }}"><i class="bi bi-arrow-left"></i> Employees</a>
@if ($errors->any())<div class="alert alert-danger mt-2">{{ $errors->first() }}</div>@endif

<div class="row g-3 mt-1">
    <div class="col-lg-5">
        <div class="adm-card p-4">
            <div class="d-flex justify-content-between">
                <h2 class="h5">{{ $e->full_name }}</h2>
                <span class="badge text-bg-{{ ['Working' => 'success', 'OnLeave' => 'warning', 'Resigned' => 'secondary'][$e->status] }} align-self-start">{{ $e->status }}</span>
            </div>
            <dl class="row small mb-0">
                <dt class="col-5 text-muted fw-normal">Code</dt><dd class="col-7">{{ $e->employee_code }}</dd>
                <dt class="col-5 text-muted fw-normal">Department</dt><dd class="col-7">{{ $e->department }}</dd>
                <dt class="col-5 text-muted fw-normal">Position</dt><dd class="col-7">{{ $e->position }}</dd>
                <dt class="col-5 text-muted fw-normal">Gender · birth</dt><dd class="col-7">{{ $e->gender }} · {{ $e->birth_date }}</dd>
                <dt class="col-5 text-muted fw-normal">Phone · email</dt><dd class="col-7">{{ $e->phone }} · {{ $e->email ?? '—' }}</dd>
                <dt class="col-5 text-muted fw-normal">Address</dt><dd class="col-7">{{ $e->address ?? '—' }}</dd>
                <dt class="col-5 text-muted fw-normal">Started</dt><dd class="col-7">{{ $e->start_date }}</dd>
                <dt class="col-5 text-muted fw-normal">Login</dt><dd class="col-7">{{ $e->login ?? 'not linked' }}</dd>
            </dl>
            @can('employee.manage')<a class="btn btn-sm btn-outline-light mt-3" href="{{ route('admin.employees.edit', $e->id) }}">Edit profile</a>@endcan
        </div>
    </div>

    <div class="col-lg-7">
        <div class="adm-card p-4 mb-3">
            <h3 class="h6">Labour contracts</h3>
            @forelse ($contracts as $c)
                <div class="d-flex justify-content-between align-items-center border-bottom border-secondary-subtle py-2 small">
                    <div>
                        <span class="fw-semibold">{{ $c->contract_no }}</span> · {{ $c->contract_type }} · {{ $c->start_date }} → {{ $c->end_date ?? 'no end' }}
                        <div class="text-muted">{{ $c->pay_type === 'Monthly' ? number_format($c->monthly_salary).' VND/month' : 'Hourly (rate by shift)' }} · allowance {{ number_format($c->monthly_allowance) }}</div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge text-bg-{{ $colors[$c->status] }}">{{ $c->status }}</span>
                        @if ($c->status === 'Active')
                            @can('contract.manage')
                                <form method="post" action="{{ route('admin.contracts.end', $c->id) }}" onsubmit="return confirm('End this contract?');">
                                    @csrf
                                    <select class="form-select form-select-sm d-inline w-auto" name="status"><option>Expired</option><option>Terminated</option></select>
                                    <button class="btn btn-sm btn-outline-danger">End</button>
                                </form>
                            @endcan
                        @endif
                    </div>
                </div>
            @empty
                <div class="small text-muted">No contracts.</div>
            @endforelse
        </div>

        @can('contract.manage')
            <form class="adm-card p-4" method="post" action="{{ route('admin.contracts.store', $e->id) }}">
                @csrf
                <h3 class="h6">New contract <span class="small text-muted fw-normal">({{ $nextContractNo }}; the current active one becomes Expired)</span></h3>
                <div class="row g-2">
                    <div class="col-md-4"><select class="form-select" name="contract_type">@foreach (['Probation', 'Fixed-term', 'Indefinite'] as $t)<option @selected(old('contract_type', 'Fixed-term') === $t)>{{ $t }}</option>@endforeach</select></div>
                    <div class="col-md-4"><input class="form-control" type="date" name="start_date" value="{{ old('start_date', today()->toDateString()) }}" required title="Start"></div>
                    <div class="col-md-4"><input class="form-control" type="date" name="end_date" value="{{ old('end_date') }}" title="End (not for indefinite)"></div>
                    <div class="col-md-4"><select class="form-select" name="pay_type"><option value="Hourly" @selected(old('pay_type', 'Hourly') === 'Hourly')>Hourly (staff)</option><option value="Monthly" @selected(old('pay_type') === 'Monthly')>Monthly salary</option></select></div>
                    <div class="col-md-4"><input class="form-control" type="number" name="monthly_salary" min="1" value="{{ old('monthly_salary') }}" placeholder="Monthly salary"></div>
                    <div class="col-md-4"><input class="form-control" type="number" name="monthly_allowance" min="0" value="{{ old('monthly_allowance', 200000) }}" placeholder="Allowance" required></div>
                    <div class="col-12"><input class="form-control" name="note" maxlength="255" placeholder="Note" value="{{ old('note') }}"></div>
                </div>
                <button class="btn btn-success w-100 mt-3">Save contract</button>
            </form>
        @endcan
    </div>
</div>
@endsection
