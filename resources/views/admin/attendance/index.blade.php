@extends('layouts.admin')
@section('title', 'Attendance')

@section('content')
@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form class="d-flex gap-2" method="get">
        <input class="form-control" type="month" name="month" value="{{ $month->format('Y-m') }}">
        <select class="form-select" name="employee">
            <option value="">All employees</option>
            @foreach ($employees as $e)<option value="{{ $e->id }}" @selected(request('employee') == $e->id)>{{ $e->employee_code }} · {{ $e->full_name }}</option>@endforeach
        </select>
        <button class="btn btn-outline-secondary">Show</button>
    </form>
    <button class="btn btn-outline-warning" data-bs-toggle="collapse" data-bs-target="#manualBox"><i class="bi bi-pencil-square"></i> Record attendance manually</button>
</div>

<form class="collapse adm-card p-3 mb-3" id="manualBox" method="post" action="{{ route('admin.attendance.manual') }}">
    @csrf
    <div class="row g-2">
        <div class="col-md-3"><select class="form-select" name="employee_id">@foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->employee_code }} · {{ $e->full_name }}</option>@endforeach</select></div>
        <div class="col-md-2"><select class="form-select" name="shift_id">@foreach ($shifts as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
        <div class="col-md-2"><input class="form-control" type="date" name="work_date" max="{{ today()->toDateString() }}" required></div>
        <div class="col-md-2"><input class="form-control" type="datetime-local" name="check_in" required title="Check-in"></div>
        <div class="col-md-2"><input class="form-control" type="datetime-local" name="check_out" required title="Check-out"></div>
        <div class="col-md-9"><input class="form-control" name="reason" placeholder="Reason (required, e.g. forgot to check in)" required minlength="5" maxlength="255"></div>
        <div class="col-md-3"><button class="btn btn-warning w-100">Save</button></div>
    </div>
</form>

<div class="adm-card">
    <div class="table-responsive">
        <table class="table adm-table align-middle">
            <thead><tr><th>Day</th><th>Employee</th><th>Shift</th><th>In</th><th>Out</th><th class="text-end">Worked</th><th class="text-end">Rate</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse ($records as $r)
                    <tr>
                        <td>{{ $r->work_date }}</td>
                        <td>{{ $r->employee_code }} · {{ $r->full_name }}</td>
                        <td>{{ $r->shift }}</td>
                        <td class="small">{{ substr($r->check_in, 0, 16) }}</td>
                        <td class="small">{{ $r->check_out ? substr($r->check_out, 0, 16) : '—' }}</td>
                        <td class="text-end">{{ $r->worked_minutes !== null ? intdiv($r->worked_minutes, 60).'h '.($r->worked_minutes % 60).'m' : '—' }}</td>
                        <td class="text-end">{{ number_format($r->hourly_rate_applied) }}</td>
                        <td>
                            <span class="badge text-bg-{{ ['Open' => 'warning', 'Closed' => 'success', 'Adjusted' => 'info'][$r->status] }}">{{ $r->status }}</span>
                            @if ($r->adjust_reason)<div class="small text-muted">{{ $r->adjust_reason }}</div>@endif
                        </td>
                        <td class="text-end"><button class="btn btn-sm btn-outline-light" data-bs-toggle="collapse" data-bs-target="#adj{{ $r->id }}">Adjust</button></td>
                    </tr>
                    <tr class="collapse" id="adj{{ $r->id }}">
                        <td colspan="9">
                            <form class="d-flex flex-wrap gap-2" method="post" action="{{ route('admin.attendance.adjust', $r->id) }}">
                                @csrf
                                <input class="form-control form-control-sm" style="max-width:13rem" type="datetime-local" name="check_in" value="{{ str_replace(' ', 'T', substr($r->check_in, 0, 16)) }}" required>
                                <input class="form-control form-control-sm" style="max-width:13rem" type="datetime-local" name="check_out" value="{{ $r->check_out ? str_replace(' ', 'T', substr($r->check_out, 0, 16)) : '' }}" required>
                                <input class="form-control form-control-sm flex-grow-1" name="reason" placeholder="Reason (required)" required minlength="5" maxlength="255">
                                <button class="btn btn-sm btn-info">Save</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-muted py-4">No attendance in {{ $month->format('m/Y') }}.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $records->links('pagination::bootstrap-5') }}</div>
@endsection
