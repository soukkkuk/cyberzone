@extends('layouts.admin')
@section('title', 'Employees')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <a class="small" href="{{ route('admin.employees', request('all') ? [] : ['all' => 1]) }}">{{ request('all') ? 'Hide' : 'Show' }} resigned employees</a>
    @can('employee.manage')<a class="btn btn-success" href="{{ route('admin.employees.create') }}"><i class="bi bi-person-plus"></i> Add employee</a>@endcan
</div>

<div class="row g-3">
    <div class="col-xl-9">
        <div class="adm-card">
            <div class="table-responsive">
                <table class="table table-hover adm-table align-middle">
                    <thead><tr><th>Code</th><th>Name</th><th>Department · Position</th><th>Login</th><th>Contract</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($employees as $e)
                            <tr>
                                <td class="fw-semibold">{{ $e->employee_code }}</td>
                                <td>{{ $e->full_name }}<div class="small text-muted">{{ $e->phone }}</div></td>
                                <td class="small">{{ $e->department }} · {{ $e->position }}</td>
                                <td class="small">{{ $e->login ?? '—' }}</td>
                                <td class="small">
                                    @if ($e->contract_no)
                                        {{ $e->contract_no }} · {{ $e->pay_type === 'Monthly' ? number_format($e->monthly_salary).'/month' : 'hourly by shift' }}
                                        @if ($e->contract_end)<div class="text-muted">until {{ $e->contract_end }}</div>@endif
                                    @else
                                        <span class="text-warning">No active contract</span>
                                    @endif
                                </td>
                                <td><span class="badge text-bg-{{ ['Working' => 'success', 'OnLeave' => 'warning', 'Resigned' => 'secondary'][$e->status] }}">{{ $e->status }}</span></td>
                                <td class="text-end"><a class="btn btn-sm btn-outline-light" href="{{ route('admin.employees.show', $e->id) }}">Open</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-3">
        @foreach (['departments' => $departments, 'positions' => $positions] as $table => $items)
            <div class="adm-card p-3 mb-3">
                <h2 class="h6 text-capitalize">{{ $table }}</h2>
                @foreach ($items as $i)<div class="small border-bottom border-secondary-subtle py-1">{{ $i->name }} <span class="text-muted">{{ $i->description }}</span></div>@endforeach
                @can('department.manage')
                    <form class="d-flex gap-1 mt-2" method="post" action="{{ route('admin.lookups.store', $table) }}">
                        @csrf
                        <input class="form-control form-control-sm" name="name" placeholder="New {{ rtrim($table, 's') }}" required maxlength="80">
                        <button class="btn btn-sm btn-outline-success"><i class="bi bi-plus"></i></button>
                    </form>
                @endcan
            </div>
        @endforeach
    </div>
</div>
@endsection
