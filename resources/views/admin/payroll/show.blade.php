@extends('layouts.admin')
@section('title', 'Payroll '.$p->employee_code.' · '.sprintf('%02d/%d', $p->pay_month, $p->pay_year))

@section('content')
<a class="small text-muted text-decoration-none" href="{{ route('admin.payroll', ['month' => sprintf('%d-%02d', $p->pay_year, $p->pay_month)]) }}"><i class="bi bi-arrow-left"></i> Payroll</a>
@if ($errors->any())<div class="alert alert-danger mt-2">{{ $errors->first() }}</div>@endif

<div class="row g-3 mt-1">
    <div class="col-lg-7">
        <div class="adm-card p-4">
            <div class="d-flex justify-content-between">
                <h2 class="h5">{{ $p->full_name }} · {{ sprintf('%02d/%d', $p->pay_month, $p->pay_year) }}</h2>
                <span class="badge text-bg-{{ $p->status === 'Confirmed' ? 'success' : 'secondary' }} align-self-start">{{ $p->status }}</span>
            </div>
            @if ($p->pay_type === 'Hourly')
                <table class="table adm-table table-sm">
                    <thead><tr><th>Shift</th><th class="text-end">Shifts</th><th class="text-end">Hours</th><th class="text-end">Rate</th><th class="text-end">Pay</th></tr></thead>
                    <tbody>
                        @foreach ($byShift as $s)
                            <tr><td>{{ $s->name }}</td><td class="text-end">{{ $s->shifts }}</td><td class="text-end">{{ round($s->minutes / 60, 2) }}</td><td class="text-end">{{ number_format($s->hourly_rate_applied) }}</td><td class="text-end">{{ number_format($s->pay) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
            <table class="table adm-table mb-0">
                <tbody>
                    <tr><td>Work pay {{ $p->pay_type === 'Monthly' ? '(monthly salary)' : '('.round($p->total_minutes / 60, 2).' h)' }}</td><td class="text-end">{{ number_format($p->work_pay) }}</td></tr>
                    <tr><td>Allowance</td><td class="text-end">{{ number_format($p->allowance) }}</td></tr>
                    <tr><td>Bonus</td><td class="text-end text-success">+{{ number_format($p->bonus) }}</td></tr>
                    <tr><td>Deduction</td><td class="text-end text-danger">−{{ number_format($p->deduction) }}</td></tr>
                    <tr class="fw-bold fs-5"><td>Net pay</td><td class="text-end">{{ number_format($p->net_pay) }} VND</td></tr>
                </tbody>
            </table>
            @if ($p->status === 'Confirmed')
                <p class="small text-muted mt-2 mb-0">Confirmed {{ substr($p->confirmed_at, 0, 16) }} by {{ $p->confirmed_email }}. Locked.</p>
            @endif
        </div>
    </div>
    <div class="col-lg-5">
        <div class="adm-card p-4 mb-3">
            <h3 class="h6">Bonuses and deductions</h3>
            @forelse ($adjustments as $a)
                <div class="small d-flex justify-content-between border-bottom border-secondary-subtle py-1">
                    <span>{{ $a->adj_type }} · {{ $a->reason }} <span class="text-muted">({{ $a->email }})</span></span>
                    <span class="{{ $a->adj_type === 'Bonus' ? 'text-success' : 'text-danger' }}">{{ number_format($a->amount) }}</span>
                </div>
            @empty
                <div class="small text-muted">None.</div>
            @endforelse

            @if ($p->status === 'Draft')
                @can('payroll.manage')
                    <form class="mt-3" method="post" action="{{ route('admin.payroll.adjust', $p->id) }}">
                        @csrf
                        <div class="d-flex gap-2 mb-2">
                            <select class="form-select" name="adj_type" style="max-width:9rem"><option>Bonus</option><option>Deduction</option></select>
                            <input class="form-control" type="number" name="amount" min="1" placeholder="Amount" required>
                        </div>
                        <input class="form-control mb-2" name="reason" placeholder="Reason (required)" required minlength="5" maxlength="255">
                        <button class="btn btn-outline-light w-100">Add</button>
                    </form>
                @endcan
            @endif
        </div>
        @if ($p->status === 'Draft')
            @can('payroll.manage')
                <form method="post" action="{{ route('admin.payroll.confirm', $p->id) }}" onsubmit="return confirm('Confirm this payroll? It cannot be changed afterwards.');">
                    @csrf
                    <button class="btn btn-success w-100"><i class="bi bi-lock"></i> Confirm payroll</button>
                </form>
            @endcan
        @endif
    </div>
</div>
@endsection
