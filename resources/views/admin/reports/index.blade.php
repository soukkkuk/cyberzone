@extends('layouts.admin')
@section('title', 'Reports')

@php
    $labels = ['revenue' => 'Revenue & sales', 'sessions' => 'Play sessions', 'inventory' => 'Inventory', 'payroll' => 'Payroll cost', 'sop' => 'S&OP'];
    $n = fn ($v) => number_format((int) $v);
    // thanh ngang đơn giản (không cần thư viện biểu đồ)
    $bar = fn ($v, $max, $color = 'bg-info') => '<div class="progress" style="height:.5rem"><div class="progress-bar '.$color.'" style="width:'.($max > 0 ? round($v * 100 / $max) : 0).'%"></div></div>';
@endphp

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <ul class="nav nav-pills">
        @foreach ($tabs as $t)
            <li class="nav-item"><a class="nav-link @if ($tab === $t) active @endif" href="{{ route('admin.reports', ['tab' => $t, 'from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">{{ $labels[$t] }}</a></li>
        @endforeach
    </ul>
    @if (in_array($tab, ['revenue', 'sessions', 'inventory']))
        <form class="d-flex gap-2" method="get">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input class="form-control form-control-sm" type="date" name="from" value="{{ $from->toDateString() }}">
            <input class="form-control form-control-sm" type="date" name="to" value="{{ $to->toDateString() }}">
            @if ($tab === 'revenue')
                <select class="form-select form-select-sm" name="group"><option value="day">By day</option><option value="month" @selected(request('group') === 'month')>By month</option></select>
            @endif
            <button class="btn btn-sm btn-outline-secondary">Apply</button>
        </form>
    @endif
</div>

@if ($tab === 'revenue')
    @php $total = $daily->sum('total'); $max = $daily->max('total'); @endphp
    <div class="row g-3 mb-3">
        @foreach ([['Revenue (paid invoices)', $total, 'text-success'], ['Play time', $daily->sum('play'), ''], ['Food & drinks', $daily->sum('product'), ''], ['Discounts given', $daily->sum('discount'), 'text-warning']] as [$label, $v, $cls])
            <div class="col-6 col-xl-3"><div class="adm-card p-3"><div class="small text-muted">{{ $label }}</div><div class="adm-kpi {{ $cls }}">{{ $n($v) }}</div></div></div>
        @endforeach
    </div>
    <div class="row g-3">
        <div class="col-xl-7">
            <div class="adm-card p-3">
                <h2 class="h6">Revenue by {{ request('group') === 'month' ? 'month' : 'day' }} <span class="small text-muted">(recognised when an invoice is Paid)</span></h2>
                <table class="table adm-table table-sm align-middle">
                    <thead><tr><th>Period</th><th class="text-end">Invoices</th><th class="text-end">Play</th><th class="text-end">Food</th><th class="text-end">Discount</th><th class="text-end">Total</th><th style="width:20%"></th></tr></thead>
                    <tbody>
                        @forelse ($daily as $d)
                            <tr><td>{{ $d->period }}</td><td class="text-end">{{ $d->invoices }}</td><td class="text-end">{{ $n($d->play) }}</td><td class="text-end">{{ $n($d->product) }}</td>
                                <td class="text-end text-warning">{{ $n($d->discount) }}</td><td class="text-end fw-semibold">{{ $n($d->total) }}</td><td>{!! $bar($d->total, $max, 'bg-success') !!}</td></tr>
                        @empty
                            <tr><td colspan="7" class="text-muted text-center">No paid invoices in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="col-xl-5">
            <div class="adm-card p-3 mb-3">
                <h2 class="h6">Money received vs revenue</h2>
                <table class="table adm-table table-sm mb-1">
                    <tr><td>Cash payments</td><td class="text-end">{{ $n($cash['cash_payments']) }}</td></tr>
                    <tr><td>Wallet payments</td><td class="text-end">{{ $n($cash['wallet_payments']) }}</td></tr>
                    <tr><td class="text-muted">… of which combo prepaid (advance until the session is paid)</td><td class="text-end text-muted">{{ $n($cash['combo_prepaid']) }}</td></tr>
                    <tr><td>Wallet top-ups online / cash <span class="small text-muted">(advance, not revenue)</span></td><td class="text-end">{{ $n($cash['topup_online']) }} / {{ $n($cash['topup_cash']) }}</td></tr>
                    <tr class="fw-semibold"><td>Money still in customer wallets <span class="small text-muted">(owed as future service)</span></td><td class="text-end">{{ $n($cash['wallet_liability']) }}</td></tr>
                </table>
            </div>
            <div class="adm-card p-3 mb-3">
                <h2 class="h6">Revenue by member tier</h2>
                @php $tmax = $byTier->max('total'); @endphp
                @foreach ($byTier as $t)
                    <div class="small d-flex justify-content-between"><span>{{ $t->tier }} · {{ $t->invoices }} invoices</span><span>{{ $n($t->total) }}</span></div>
                    {!! $bar($t->total, $tmax) !!}
                @endforeach
            </div>
            <div class="adm-card p-3">
                <h2 class="h6">Best-selling products</h2>
                @foreach ($top as $p)
                    <div class="small d-flex justify-content-between border-bottom border-secondary-subtle py-1">
                        <span>{{ $p->sku }} · {{ $p->name }} @if ($p->product_kind === 'Combo')<span class="badge text-bg-info">Combo</span>@endif</span><span>{{ $p->qty }} · {{ $n($p->revenue) }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@endif

@if ($tab === 'sessions')
    <div class="row g-3 mb-3">
        @foreach ([['Sessions', $n($s['count'])], ['by members', $n($s['members'])], ['Average length', intdiv($s['avg_minutes'], 60).'h '.($s['avg_minutes'] % 60).'m'], ['Machine utilisation', $s['utilization'].'%']] as [$label, $v])
            <div class="col-6 col-xl-3"><div class="adm-card p-3"><div class="small text-muted">{{ $label }}</div><div class="adm-kpi">{{ $v }}</div></div></div>
        @endforeach
    </div>
    <div class="row g-3">
        <div class="col-xl-6">
            <div class="adm-card p-3 mb-3">
                <h2 class="h6">By zone and package</h2>
                @foreach ($s['by_zone'] as $z)<div class="small d-flex justify-content-between"><span>{{ $z->zone }}</span><span>{{ $z->sessions }} sessions · {{ $n($z->minutes / 60) }} h</span></div>@endforeach
                <hr class="border-secondary-subtle">
                @foreach ($s['by_plan'] as $p)<div class="small d-flex justify-content-between"><span>{{ \App\Support\PlanType::short($p->plan_type) }}</span><span>{{ $p->sessions }}</span></div>@endforeach
            </div>
            <div class="adm-card p-3">
                <h2 class="h6">Top members by play time</h2>
                @foreach ($s['top_members'] as $m)<div class="small d-flex justify-content-between"><span>{{ $m->customer_code }} · {{ $m->full_name }}</span><span>{{ $m->sessions }} · {{ round($m->minutes / 60, 1) }} h</span></div>@endforeach
            </div>
        </div>
        <div class="col-xl-6">
            <div class="adm-card p-3">
                <h2 class="h6">Sessions by start hour</h2>
                @php $hmax = $s['by_hour']->max(); @endphp
                @for ($h = 0; $h < 24; $h++)
                    @if (isset($s['by_hour'][$h]))
                        <div class="small d-flex align-items-center gap-2"><span style="width:3rem">{{ sprintf('%02d:00', $h) }}</span><div class="flex-grow-1">{!! $bar($s['by_hour'][$h], $hmax) !!}</div><span style="width:2.5rem" class="text-end">{{ $s['by_hour'][$h] }}</span></div>
                    @endif
                @endfor
            </div>
        </div>
    </div>
@endif

@if ($tab === 'inventory')
    <div class="row g-3 mb-3">
        <div class="col-md-4"><div class="adm-card p-3"><div class="small text-muted">Stock value (at cost)</div><div class="adm-kpi">{{ $n($inv['value']) }}</div></div></div>
        <div class="col-md-4"><div class="adm-card p-3"><div class="small text-muted">Items below minimum</div><div class="adm-kpi text-warning">{{ $inv['low']->count() }}</div></div></div>
        <div class="col-md-4"><div class="adm-card p-3"><div class="small text-muted">Units in / out in period</div><div class="adm-kpi">{{ $n($inv['products']->sum('qty_in')) }} / {{ $n($inv['products']->sum('qty_out')) }}</div></div></div>
    </div>
    <div class="adm-card">
        <div class="table-responsive">
            <table class="table adm-table table-sm align-middle">
                <thead><tr><th>Product</th><th class="text-end">In</th><th class="text-end">Out</th><th class="text-end">Stock</th><th class="text-end">Min</th><th class="text-end">Value</th></tr></thead>
                <tbody>
                    @foreach ($inv['products'] as $p)
                        <tr class="{{ $p->stock_qty < $p->reorder_level ? 'text-warning' : '' }}"><td>{{ $p->sku }} · {{ $p->name }}</td><td class="text-end">{{ $p->qty_in }}</td><td class="text-end">{{ $p->qty_out }}</td>
                            <td class="text-end fw-semibold">{{ $p->stock_qty }}</td><td class="text-end">{{ $p->reorder_level }}</td><td class="text-end">{{ $n($p->value) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

@if ($tab === 'payroll')
    <form class="d-flex gap-2 mb-3" method="get"><input type="hidden" name="tab" value="payroll">
        <input class="form-control form-control-sm" style="max-width:8rem" type="number" name="year" value="{{ $year }}"><button class="btn btn-sm btn-outline-secondary">Show</button></form>
    <div class="adm-card p-3">
        <table class="table adm-table align-middle">
            <thead><tr><th>Month</th><th class="text-end">Employees</th><th class="text-end">Confirmed</th><th class="text-end">Net pay total</th></tr></thead>
            <tbody>
                @forelse ($cost as $c)
                    <tr><td>{{ sprintf('%02d/%d', $c->pay_month, $year) }}</td><td class="text-end">{{ $c->employees }}</td><td class="text-end">{{ $c->confirmed }}</td><td class="text-end fw-semibold">{{ $n($c->total) }}</td></tr>
                @empty
                    <tr><td colspan="4" class="text-muted text-center">No payrolls calculated for {{ $year }}.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endif

@if ($tab === 'sop')
    <div class="adm-card p-3 mb-3 small">
        <strong>S&amp;OP (Sales &amp; Operations Planning)</strong> puts demand next to supply every week so the manager can balance them:
        sales and play time (demand) against stock received and machine hours (supply), then checks next week's plan.
    </div>
    <div class="adm-card p-3 mb-3">
        <h2 class="h6">Last 4 weeks</h2>
        <table class="table adm-table align-middle">
            <thead><tr><th>Week</th><th class="text-end">Revenue</th><th class="text-end">Units sold (demand)</th><th class="text-end">Units received (supply)</th><th class="text-end">Play hours</th><th class="text-end">Machine use</th></tr></thead>
            <tbody>
                @foreach ($sop['weeks'] as $w)
                    <tr><td>{{ $w['label'] }}</td><td class="text-end">{{ $n($w['revenue']) }}</td><td class="text-end">{{ $n($w['units_sold']) }}</td><td class="text-end">{{ $n($w['units_received']) }}</td>
                        <td class="text-end">{{ $n($w['play_hours']) }}</td><td class="text-end">{{ round($w['play_hours'] * 100 / $sop['capacity_hours'], 1) }}%</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="row g-3">
        <div class="col-md-6">
            <div class="adm-card p-3 h-100">
                <h2 class="h6">Next week · food &amp; drinks (MPS)</h2>
                <div class="small d-flex justify-content-between"><span>Forecast demand (units)</span><strong>{{ $n($sop['forecast_units']) }}</strong></div>
                <div class="small d-flex justify-content-between"><span>Still to order (replenishment formula)</span><strong>{{ $n($sop['suggested_units']) }}</strong></div>
                <div class="small d-flex justify-content-between"><span>Already planned supply (draft + ordered receipts)</span><strong>{{ $n($sop['planned_supply']) }}</strong></div>
                @can('stock.view')<a class="small" href="{{ route('admin.planning') }}">Open replenishment planning →</a>@endcan
            </div>
        </div>
        <div class="col-md-6">
            <div class="adm-card p-3 h-100">
                <h2 class="h6">Next week · machines</h2>
                <div class="small d-flex justify-content-between"><span>Expected play hours (4-week average)</span><strong>{{ $n($sop['forecast_play_hours']) }}</strong></div>
                <div class="small d-flex justify-content-between"><span>Capacity (machines × 24 h × 7)</span><strong>{{ $n($sop['capacity_hours']) }}</strong></div>
                <div class="small d-flex justify-content-between"><span>Expected utilisation</span><strong>{{ round($sop['forecast_play_hours'] * 100 / $sop['capacity_hours'], 1) }}%</strong></div>
            </div>
        </div>
    </div>
@endif
@endsection
