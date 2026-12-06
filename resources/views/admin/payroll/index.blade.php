@extends('layouts.admin')
@section('title', 'Payroll')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form class="d-flex gap-2" method="get">
        <input class="form-control" type="month" name="month" value="{{ $month->format('Y-m') }}">
        <button class="btn btn-outline-secondary">Show</button>
    </form>
    @can('payroll.manage')
        <form method="post" action="{{ route('admin.payroll.calculate') }}" class="d-flex gap-2">
            @csrf
            <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
            <button class="btn btn-success"><i class="bi bi-calculator"></i> Calculate {{ $month->format('m/Y') }}</button>
        </form>
    @endcan
</div>
@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<p class="small text-muted">Staff: Σ(worked minutes × shift rate ÷ 60). Manager: fixed monthly salary. Net = work pay + allowance + bonus − deduction. Confirmed payrolls are locked (BR10).</p>

<div class="adm-card">
    <div class="table-responsive">
        <table class="table table-hover adm-table align-middle">
            <thead><tr><th>Employee</th><th>Type</th><th class="text-end">Hours</th><th class="text-end">Work pay</th><th class="text-end">Allowance</th><th class="text-end">Bonus</th><th class="text-end">Deduction</th><th class="text-end">Net pay</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse ($rows as $r)
                    <tr>
                        <td><span class="fw-semibold">{{ $r->employee_code }}</span> {{ $r->full_name }} <span class="small text-muted">· {{ $r->position }}</span></td>
                        <td>{{ $r->pay_type }}</td>
                        <td class="text-end">{{ $r->pay_type === 'Hourly' ? round($r->total_minutes / 60, 1) : '—' }}</td>
                        <td class="text-end">{{ number_format($r->work_pay) }}</td>
                        <td class="text-end">{{ number_format($r->allowance) }}</td>
                        <td class="text-end text-success">{{ $r->bonus ? number_format($r->bonus) : '—' }}</td>
                        <td class="text-end text-danger">{{ $r->deduction ? number_format($r->deduction) : '—' }}</td>
                        <td class="text-end fw-bold">{{ number_format($r->net_pay) }}</td>
                        <td><span class="badge text-bg-{{ $r->status === 'Confirmed' ? 'success' : 'secondary' }}">{{ $r->status }}</span></td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-light" href="{{ route('admin.payroll.show', $r->id) }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center text-muted py-4">No payroll for {{ $month->format('m/Y') }} yet. Press Calculate.</td></tr>
                @endforelse
                @if ($rows->isNotEmpty())
                    <tr class="fw-bold"><td colspan="7">Total</td><td class="text-end">{{ number_format($rows->sum('net_pay')) }} VND</td><td colspan="2"></td></tr>
                @endif
            </tbody>
        </table>
    </div>
</div>
@endsection
