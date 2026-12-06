@extends('layouts.admin')
@section('title', 'Work schedule')

@section('content')
@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="btn-group">
        <a class="btn btn-outline-secondary" href="{{ route('admin.schedules', ['week' => $monday->copy()->subWeek()->toDateString()]) }}"><i class="bi bi-chevron-left"></i></a>
        <span class="btn btn-outline-secondary disabled">Week {{ $monday->format('d/m') }} – {{ $monday->copy()->addDays(6)->format('d/m/Y') }}</span>
        <a class="btn btn-outline-secondary" href="{{ route('admin.schedules', ['week' => $monday->copy()->addWeek()->toDateString()]) }}"><i class="bi bi-chevron-right"></i></a>
    </div>
    <span class="small text-muted">
        @foreach ($shifts as $s){{ $s->code }} {{ substr($s->start_time, 0, 5) }}–{{ substr($s->end_time, 0, 5) }} ({{ number_format($s->hourly_rate) }}/h)@if (! $loop->last) · @endif @endforeach
    </span>
</div>

<div class="adm-card">
    <div class="table-responsive">
        <table class="table adm-table table-sm align-middle">
            <thead>
                <tr><th>Employee</th>
                    @foreach ($days as $d)<th class="{{ $d->isToday() ? 'text-info' : '' }}">{{ $d->format('D d/m') }}</th>@endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($employees as $e)
                    <tr>
                        <td class="text-nowrap small"><span class="fw-semibold">{{ $e->employee_code }}</span><br>{{ $e->full_name }}</td>
                        @foreach ($days as $d)
                            @php $key = $e->id.'|'.$d->toDateString(); @endphp
                            <td style="min-width:8rem">
                                @foreach ($cells[$key] ?? [] as $c)
                                    <div class="d-flex justify-content-between align-items-center badge text-bg-{{ $c->code === 'NIGHT' ? 'primary' : 'success' }} w-100 mb-1">
                                        <span>{{ $c->name }}</span>
                                        @if ($c->attended)
                                            <i class="bi bi-check2" title="Worked"></i>
                                        @else
                                            <form method="post" action="{{ route('admin.schedules.cancel', $c->id) }}">@csrf<button class="btn btn-link btn-sm text-white p-0 ms-1" title="Cancel"><i class="bi bi-x"></i></button></form>
                                        @endif
                                    </div>
                                @endforeach
                                @unless ($d->lt(today()))
                                    <form method="post" action="{{ route('admin.schedules.assign') }}" class="d-flex gap-1">
                                        @csrf
                                        <input type="hidden" name="employee_id" value="{{ $e->id }}"><input type="hidden" name="work_date" value="{{ $d->toDateString() }}">
                                        <select class="form-select form-select-sm" name="shift_id">@foreach ($shifts as $s)<option value="{{ $s->id }}">{{ $s->code }}</option>@endforeach</select>
                                        <button class="btn btn-sm btn-outline-success" title="Add"><i class="bi bi-plus"></i></button>
                                    </form>
                                @endunless
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

@can('shift.manage')
    <h2 class="h6 text-muted text-uppercase mt-4">Shifts and pay rates</h2>
    <div class="row g-2">
        @foreach ($allShifts as $s)
            <div class="col-md-4">
                <form class="adm-card p-3" method="post" action="{{ route('admin.shifts.update', $s->id) }}">
                    @csrf
                    <div class="fw-semibold">{{ $s->name }} <span class="small text-muted">{{ substr($s->start_time, 0, 5) }}–{{ substr($s->end_time, 0, 5) }}</span></div>
                    <div class="d-flex gap-2 mt-2">
                        <input class="form-control form-control-sm" type="number" name="hourly_rate" value="{{ $s->hourly_rate }}" min="1000" required>
                        <select class="form-select form-select-sm" name="is_active"><option value="1" @selected($s->is_active)>Active</option><option value="0" @selected(! $s->is_active)>Inactive</option></select>
                        <button class="btn btn-sm btn-outline-light">Save</button>
                    </div>
                </form>
            </div>
        @endforeach
    </div>
@endcan
@endsection
