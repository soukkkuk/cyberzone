@extends('layouts.admin')
@section('title', 'My attendance')

@section('content')
@if (! $employee)
    <div class="adm-card p-4 text-muted">Your account is not linked to a working employee profile.</div>
@else
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <div class="row g-3">
        <div class="col-lg-5">
            <div class="adm-card p-4 text-center">
                <div class="small text-muted">{{ $employee->employee_code }} · {{ $employee->full_name }}</div>
                <div class="display-6 fw-bold my-2" id="clock">{{ now()->format('H:i') }}</div>
                @if ($open)
                    <p class="mb-3">Checked in at <strong>{{ substr($open->check_in, 11, 5) }}</strong> · {{ $open->shift }} ({{ $open->work_date }})</p>
                    <form method="post" action="{{ route('admin.attendance.checkout') }}">
                        @csrf
                        <button class="btn btn-danger btn-lg w-100" onclick="return confirm('Check out now?');"><i class="bi bi-box-arrow-right"></i> Check out</button>
                    </form>
                @elseif ($next)
                    <p class="mb-3">{{ $next->name }} · {{ $next->start->format('d/m H:i') }}–{{ $next->end->format('H:i') }}</p>
                    <form method="post" action="{{ route('admin.attendance.checkin') }}">
                        @csrf
                        <button class="btn btn-success btn-lg w-100"><i class="bi bi-box-arrow-in-right"></i> Check in</button>
                    </form>
                @else
                    <p class="text-muted mb-0">No shift to start now. You can check in up to 30 minutes before a scheduled shift.</p>
                @endif
            </div>
            <div class="adm-card p-3 mt-3">
                <h2 class="h6">My upcoming shifts</h2>
                @forelse ($upcoming as $u)
                    <div class="small d-flex justify-content-between border-bottom border-secondary-subtle py-1">
                        <span>{{ \Illuminate\Support\Carbon::parse($u->work_date)->format('D d/m') }}</span>
                        <span>{{ $u->name }} {{ substr($u->start_time, 0, 5) }}–{{ substr($u->end_time, 0, 5) }}</span>
                    </div>
                @empty
                    <div class="small text-muted">No shifts scheduled.</div>
                @endforelse
            </div>
        </div>
        <div class="col-lg-7">
            <div class="adm-card p-3">
                <h2 class="h6">My recent attendance</h2>
                <table class="table adm-table table-sm align-middle">
                    <thead><tr><th>Day</th><th>Shift</th><th>In</th><th>Out</th><th class="text-end">Worked</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse ($recent as $r)
                            <tr>
                                <td>{{ $r->work_date }}</td><td>{{ $r->shift }}</td>
                                <td>{{ substr($r->check_in, 11, 5) }}</td><td>{{ $r->check_out ? substr($r->check_out, 11, 5) : '—' }}</td>
                                <td class="text-end">{{ $r->worked_minutes !== null ? intdiv($r->worked_minutes, 60).'h '.($r->worked_minutes % 60).'m' : '—' }}</td>
                                <td><span class="badge text-bg-{{ ['Open' => 'warning', 'Closed' => 'success', 'Adjusted' => 'info'][$r->status] }}">{{ $r->status }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-muted text-center">Nothing yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endif
@endsection
