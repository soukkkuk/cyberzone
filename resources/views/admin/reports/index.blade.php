@extends('layouts.admin')
@section('title', 'Reports')

@php
    $labels = ['revenue' => 'Revenue & sales', 'profit' => 'Profit & loss', 'sessions' => 'Play sessions', 'inventory' => 'Inventory', 'payroll' => 'Payroll cost', 'sop' => 'S&OP'];
    $n = fn ($v) => number_format((int) $v);
    // số gọn cho thẻ KPI / giữa biểu đồ: 68.9M, 520K
    $short = function ($v) {
        $a = abs($v); $s = $v < 0 ? '−' : '';
        return $s.($a >= 1e6 ? round($a / 1e6, 1).'M' : ($a >= 1e3 ? round($a / 1e3).'K' : (string) round($a)));
    };
    // thanh ngang gradient
    $hbar = fn ($v, $max, $from = '#6366f1', $to = '#06b6d4') => '<div class="hbar"><span style="--from:'.$from.';--to:'.$to.';width:'.($max > 0 ? max(2, round($v * 100 / $max)) : 0).'%"></span></div>';
    // bảng màu dùng chung
    $C = ['blue' => ['#6366f1', '#3b82f6'], 'teal' => ['#0891b2', '#2dd4bf'], 'orange' => ['#f59e0b', '#facc15'], 'pink' => ['#db2777', '#f472b6'], 'green' => ['#059669', '#4ade80'], 'violet' => ['#7c3aed', '#c084fc']];
    $tierColor = ['Bronze' => '#cd7f32', 'Silver' => '#c0c7d1', 'Gold' => '#facc15'];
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

{{-- ======================= DOANH THU ======================= --}}
@if ($tab === 'revenue')
    @php
        $total = $daily->sum('total'); $max = $daily->max('total');
        $byMonth = request('group') === 'month';
        $periodLabel = fn ($p) => $byMonth ? \Illuminate\Support\Carbon::parse($p.'-01')->format('M y') : \Illuminate\Support\Carbon::parse($p)->format('d/m');
    @endphp
    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3"><x-kpi tone="green" icon="cash-stack" label="Revenue (paid invoices)" :value="$n($total)" :sub="$daily->sum('invoices').' invoices'"/></div>
        <div class="col-6 col-xl-3"><x-kpi tone="blue" icon="controller" label="Play time" :value="$n($daily->sum('play'))"/></div>
        <div class="col-6 col-xl-3"><x-kpi tone="orange" icon="cup-hot-fill" label="Food & drinks" :value="$n($daily->sum('product'))"/></div>
        <div class="col-6 col-xl-3"><x-kpi tone="pink" icon="tag-fill" label="Discounts given" :value="$n($daily->sum('discount'))"/></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-xl-8"><div class="chart-card">
            <div class="chart-title"><i class="bi bi-bar-chart-fill"></i> Revenue by {{ $byMonth ? 'month' : 'day' }}</div>
            <x-chart.bars stacked :height="230" :labels="$daily->map(fn ($d) => $periodLabel($d->period))" :series="[
                ['name' => 'Play time', 'values' => $daily->pluck('play'), 'from' => $C['blue'][0], 'to' => $C['blue'][1]],
                ['name' => 'Food & drinks', 'values' => $daily->pluck('product'), 'from' => $C['orange'][0], 'to' => $C['orange'][1]],
            ]"/>
        </div></div>
        <div class="col-xl-4"><div class="chart-card">
            <div class="chart-title"><i class="bi bi-pie-chart-fill"></i> Revenue mix</div>
            <x-chart.donut :center="$short($total)" sub="revenue" :items="[
                ['label' => 'Play time', 'value' => (int) $daily->sum('play'), 'color' => $C['blue'][1]],
                ['label' => 'Food & drinks', 'value' => (int) $daily->sum('product'), 'color' => $C['orange'][1]],
            ]"/>
        </div></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-xl-4"><div class="chart-card">
            <div class="chart-title"><i class="bi bi-award-fill"></i> Revenue by member tier</div>
            <x-chart.donut :center="$byTier->sum('invoices')" sub="invoices" :items="$byTier->map(fn ($t) => ['label' => $t->tier.' · '.$t->invoices, 'value' => (int) $t->total, 'color' => $tierColor[$t->tier] ?? '#64748b'])"/>
        </div></div>
        <div class="col-xl-4"><div class="chart-card">
            <div class="chart-title"><i class="bi bi-wallet2"></i> Payments by method</div>
            <x-chart.donut :center="$short($cash['cash_payments'] + $cash['wallet_payments'])" sub="received" :items="[
                ['label' => 'Cash', 'value' => $cash['cash_payments'], 'color' => $C['green'][1]],
                ['label' => 'Wallet', 'value' => $cash['wallet_payments'], 'color' => $C['violet'][1]],
            ]"/>
        </div></div>
        <div class="col-xl-4"><div class="chart-card">
            <div class="chart-title"><i class="bi bi-trophy-fill"></i> Best-selling products</div>
            @php $pmax = $top->max('revenue'); @endphp
            @forelse ($top->take(6) as $p)
                <div class="small d-flex justify-content-between mt-1">
                    <span class="text-truncate">{{ $p->name }} @if ($p->product_kind === 'Combo')<span class="badge text-bg-info">Combo</span>@endif</span>
                    <span class="text-nowrap ms-2">{{ $p->qty }} · <strong>{{ $n($p->revenue) }}</strong></span>
                </div>
                {!! $hbar($p->revenue, $pmax, $C['orange'][0], $C['pink'][1]) !!}
            @empty
                <div class="small text-muted">No completed orders in this period.</div>
            @endforelse
        </div></div>
    </div>

    <div class="row g-3">
        <div class="col-xl-7">
            <div class="adm-card p-3">
                <h2 class="h6">Revenue by {{ $byMonth ? 'month' : 'day' }} <span class="small text-muted">(recognised when an invoice is Paid)</span></h2>
                <div class="table-responsive" style="max-height: 24rem">
                    <table class="table adm-table table-sm align-middle">
                        <thead><tr><th>Period</th><th class="text-end">Invoices</th><th class="text-end">Play</th><th class="text-end">Food</th><th class="text-end">Discount</th><th class="text-end">Total</th><th style="width:18%"></th></tr></thead>
                        <tbody>
                            @forelse ($daily as $d)
                                <tr><td>{{ $d->period }}</td><td class="text-end">{{ $d->invoices }}</td><td class="text-end">{{ $n($d->play) }}</td><td class="text-end">{{ $n($d->product) }}</td>
                                    <td class="text-end text-warning">{{ $n($d->discount) }}</td><td class="text-end fw-semibold">{{ $n($d->total) }}</td><td>{!! $hbar($d->total, $max, $C['green'][0], $C['green'][1]) !!}</td></tr>
                            @empty
                                <tr><td colspan="7" class="text-muted text-center">No paid invoices in this period.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-xl-5">
            <div class="adm-card p-3">
                <h2 class="h6">Money received vs revenue</h2>
                <table class="table adm-table table-sm mb-1">
                    <tr><td>Cash payments</td><td class="text-end">{{ $n($cash['cash_payments']) }}</td></tr>
                    <tr><td>Wallet payments</td><td class="text-end">{{ $n($cash['wallet_payments']) }}</td></tr>
                    <tr><td class="text-muted">… of which combo prepaid (advance until the session is paid)</td><td class="text-end text-muted">{{ $n($cash['combo_prepaid']) }}</td></tr>
                    <tr><td>Wallet top-ups online / cash <span class="small text-muted">(advance, not revenue)</span></td><td class="text-end">{{ $n($cash['topup_online']) }} / {{ $n($cash['topup_cash']) }}</td></tr>
                    <tr class="fw-semibold"><td>Money still in customer wallets <span class="small text-muted">(owed as future service)</span></td><td class="text-end">{{ $n($cash['wallet_liability']) }}</td></tr>
                </table>
            </div>
        </div>
    </div>
@endif

{{-- ======================= LÃI / LỖ ======================= --}}
@if ($tab === 'profit')
    @php
        $t = $pl['total'];
        $signed = fn ($v) => ($v < 0 ? '−' : '').number_format(abs($v));
        $cls = fn ($v) => $v < 0 ? 'text-danger' : 'text-success';
        $monthName = fn ($m) => \Illuminate\Support\Carbon::create($year, $m, 1)->format('M Y');
        $maxAbs = max(1, $pl['rows']->max(fn ($r) => abs($r->net)) ?? 1);
    @endphp
    <form class="d-flex gap-2 mb-3" method="get"><input type="hidden" name="tab" value="profit">
        <input class="form-control form-control-sm" style="max-width:8rem" type="number" name="year" value="{{ $year }}"><button class="btn btn-sm btn-outline-secondary">Show</button></form>

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3"><x-kpi tone="blue" icon="cash-stack" :label="'Revenue · '.$year" :value="$signed($t->revenue)"/></div>
        <div class="col-6 col-xl-3"><x-kpi tone="orange" icon="box-seam-fill" :label="'Cost of goods sold · '.$year" :value="$signed(-$t->cogs)"/></div>
        <div class="col-6 col-xl-3"><x-kpi tone="teal" icon="graph-up-arrow" :label="'Gross profit · '.$year" :value="$signed($t->gross)" :sub="$t->gross_margin !== null ? 'margin '.$t->gross_margin.'%' : null"/></div>
        <div class="col-6 col-xl-3"><x-kpi :tone="$t->net < 0 ? 'red' : 'green'" :icon="$t->net < 0 ? 'graph-down-arrow' : 'piggy-bank-fill'" :label="'Net profit · '.$year" :value="$signed($t->net)" :sub="$t->net_margin !== null ? 'margin '.$t->net_margin.'%' : null"/></div>
    </div>

    @if ($pl['rows']->isNotEmpty())
        <div class="row g-3 mb-3">
            <div class="col-xl-7"><div class="chart-card">
                <div class="chart-title"><i class="bi bi-bar-chart-fill"></i> Revenue, costs and net profit by month</div>
                <x-chart.bars :height="230" :labels="$pl['rows']->map(fn ($r) => \Illuminate\Support\Carbon::create($year, $r->month, 1)->format('M'))" :series="[
                    ['name' => 'Revenue', 'values' => $pl['rows']->pluck('revenue'), 'from' => $C['blue'][0], 'to' => $C['blue'][1]],
                    ['name' => 'Costs (goods + losses + payroll)', 'values' => $pl['rows']->map(fn ($r) => $r->cogs + $r->losses + $r->payroll), 'from' => $C['orange'][0], 'to' => $C['orange'][1]],
                    ['name' => 'Net profit', 'values' => $pl['rows']->pluck('net'), 'from' => $C['green'][0], 'to' => $C['green'][1]],
                ]"/>
            </div></div>
            <div class="col-md-6 col-xl-2"><div class="chart-card d-flex flex-column justify-content-around gap-3">
                <x-chart.ring :percent="$t->gross_margin ?? 0" label="Gross margin" :from="$C['teal'][0]" :to="$C['teal'][1]"/>
                <x-chart.ring :percent="$t->net_margin ?? 0" label="Net margin" :from="$C['green'][0]" :to="$C['green'][1]"/>
            </div></div>
            <div class="col-md-6 col-xl-3"><div class="chart-card">
                <div class="chart-title"><i class="bi bi-pie-chart-fill"></i> Where revenue goes</div>
                <x-chart.donut :center="$short($t->revenue)" sub="revenue" :items="[
                    ['label' => 'Cost of goods', 'value' => $t->cogs, 'color' => $C['orange'][1]],
                    ['label' => 'Stock losses', 'value' => $t->losses, 'color' => $C['pink'][1]],
                    ['label' => 'Payroll', 'value' => $t->payroll, 'color' => $C['violet'][1]],
                    ['label' => 'Net profit', 'value' => max(0, $t->net), 'color' => $C['green'][1]],
                ]" :format="$short"/>
            </div></div>
        </div>
    @endif

    <div class="adm-card p-3 mb-3">
        <h2 class="h6">Profit &amp; loss by month</h2>
        <div class="table-responsive">
            <table class="table adm-table table-sm align-middle">
                <thead><tr>
                    <th>Month</th><th class="text-end">Revenue</th><th class="text-end">Cost of goods sold</th><th class="text-end">Gross profit</th>
                    <th class="text-end">Stock losses</th><th class="text-end">Payroll</th><th class="text-end">Net profit</th><th class="text-end">Net margin</th><th style="width:14%"></th>
                </tr></thead>
                <tbody>
                    @forelse ($pl['rows'] as $r)
                        <tr>
                            <td>{{ $monthName($r->month) }}</td>
                            <td class="text-end">{{ number_format($r->revenue) }}</td>
                            <td class="text-end text-warning">−{{ number_format($r->cogs) }}</td>
                            <td class="text-end">{{ $signed($r->gross) }}</td>
                            <td class="text-end text-warning">{{ $r->losses ? '−'.number_format($r->losses) : '—' }}</td>
                            <td class="text-end text-warning">
                                @if ($r->payroll_status === 'none')
                                    <span class="badge text-bg-secondary" title="Payroll not calculated for this month yet">not calculated</span>
                                @else
                                    −{{ number_format($r->payroll) }} @if ($r->payroll_status === 'draft')<span class="badge text-bg-dark border" title="Not confirmed yet">draft</span>@endif
                                @endif
                            </td>
                            <td class="text-end fw-bold {{ $cls($r->net) }}">{{ $signed($r->net) }}</td>
                            <td class="text-end">{{ $r->net_margin !== null ? $r->net_margin.'%' : '—' }}</td>
                            <td>{!! $r->net < 0 ? $hbar(abs($r->net), $maxAbs, '#b91c1c', '#f43f5e') : $hbar($r->net, $maxAbs, $C['green'][0], $C['green'][1]) !!}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-muted py-4">No revenue or costs recorded in {{ $year }}.</td></tr>
                    @endforelse
                    @if ($pl['rows']->isNotEmpty())
                        <tr class="fw-bold">
                            <td>Total</td><td class="text-end">{{ number_format($t->revenue) }}</td><td class="text-end">−{{ number_format($t->cogs) }}</td>
                            <td class="text-end">{{ $signed($t->gross) }}</td><td class="text-end">{{ $t->losses ? '−'.number_format($t->losses) : '—' }}</td><td class="text-end">−{{ number_format($t->payroll) }}</td>
                            <td class="text-end {{ $cls($t->net) }}">{{ $signed($t->net) }}</td><td class="text-end">{{ $t->net_margin !== null ? $t->net_margin.'%' : '—' }}</td><td></td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>
    </div>

    <div class="adm-card p-3 small text-muted">
        <div class="fw-semibold text-light mb-1">How it is calculated</div>
        <ul class="mb-2">
            <li><strong>Revenue</strong> = paid invoices (play time + food − discounts), by payment month.</li>
            <li><strong>Cost of goods sold</strong> = items taken out of stock for sales × cost price (a Gamer Combo counts its noodles, water and snack).</li>
            <li><strong>Stock losses</strong> = damaged, expired or internal-use stock issues × cost price.</li>
            <li><strong>Payroll</strong> = net pay of the month's payrolls (calculate them on the Payroll page).</li>
            <li><strong>Net profit</strong> = Revenue − Cost of goods sold − Stock losses − Payroll.</li>
        </ul>
        <div><i class="bi bi-info-circle"></i> Limits of this small finance module: cost of goods uses the product's current cost price (orders do not store the cost at the time of sale),
            and other operating costs such as electricity or rent are not recorded in the system.</div>
    </div>
@endif

{{-- ======================= PHIÊN CHƠI ======================= --}}
@if ($tab === 'sessions')
    @php
        $hours = collect(range(0, 23));
        $memberPct = $s['count'] ? round($s['members'] * 100 / $s['count'], 1) : 0;
        $zoneColors = [$C['blue'][1], $C['violet'][1], $C['teal'][1], $C['orange'][1]];
        $planColors = [$C['teal'][1], $C['orange'][1], $C['pink'][1], $C['violet'][1], $C['blue'][1]];
        $mmax = $s['top_members']->max('minutes');
    @endphp
    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3"><x-kpi tone="blue" icon="joystick" label="Sessions" :value="$n($s['count'])"/></div>
        <div class="col-6 col-xl-3"><x-kpi tone="violet" icon="person-badge-fill" label="by members" :value="$n($s['members'])" :sub="$memberPct.'% of sessions'"/></div>
        <div class="col-6 col-xl-3"><x-kpi tone="teal" icon="hourglass-split" label="Average length" :value="intdiv($s['avg_minutes'], 60).'h '.($s['avg_minutes'] % 60).'m'"/></div>
        <div class="col-6 col-xl-3"><x-kpi tone="orange" icon="pc-display" label="Machine utilisation" :value="$s['utilization'].'%'"/></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-xl-8"><div class="chart-card">
            <div class="chart-title"><i class="bi bi-clock-fill"></i> Sessions by start hour</div>
            <x-chart.bars :height="220" :labels="$hours->map(fn ($h) => sprintf('%02d', $h))" :series="[
                ['name' => 'Sessions', 'values' => $hours->map(fn ($h) => (int) ($s['by_hour'][$h] ?? 0)), 'from' => $C['teal'][0], 'to' => $C['violet'][1]],
            ]"/>
        </div></div>
        <div class="col-xl-4"><div class="chart-card d-flex justify-content-around align-items-center flex-wrap gap-3">
            <x-chart.ring :percent="$s['utilization']" label="Machine use" :from="$C['orange'][0]" :to="$C['orange'][1]">of all machine time</x-chart.ring>
            <x-chart.ring :percent="$memberPct" label="Members" :from="$C['violet'][0]" :to="$C['violet'][1]">share of sessions</x-chart.ring>
        </div></div>
    </div>

    <div class="row g-3">
        <div class="col-xl-4"><div class="chart-card">
            <div class="chart-title"><i class="bi bi-grid-3x3-gap-fill"></i> Play hours by zone</div>
            <x-chart.donut :center="$n($s['by_zone']->sum('minutes') / 60)" sub="hours" :items="$s['by_zone']->values()->map(fn ($z, $i) => ['label' => $z->zone.' · '.$z->sessions.' sessions', 'value' => (int) round($z->minutes / 60), 'color' => $zoneColors[$i % 4]])"/>
        </div></div>
        <div class="col-xl-4"><div class="chart-card">
            <div class="chart-title"><i class="bi bi-ticket-perforated-fill"></i> Sessions by package</div>
            <x-chart.donut :center="$n($s['count'])" sub="sessions" :items="$s['by_plan']->values()->map(fn ($p, $i) => ['label' => \App\Support\PlanType::short($p->plan_type), 'value' => (int) $p->sessions, 'color' => $planColors[$i % 5]])"/>
        </div></div>
        <div class="col-xl-4"><div class="chart-card">
            <div class="chart-title"><i class="bi bi-star-fill"></i> Top members by play time</div>
            @forelse ($s['top_members'] as $m)
                <div class="small d-flex justify-content-between mt-1"><span class="text-truncate">{{ $m->customer_code }} · {{ $m->full_name }}</span><span class="text-nowrap ms-2">{{ $m->sessions }} · <strong>{{ round($m->minutes / 60, 1) }} h</strong></span></div>
                {!! $hbar($m->minutes, $mmax, $C['violet'][0], $C['pink'][1]) !!}
            @empty
                <div class="small text-muted">No member sessions in this period.</div>
            @endforelse
        </div></div>
    </div>
@endif

{{-- ======================= TỒN KHO ======================= --}}
@if ($tab === 'inventory')
    @php
        $moving = $inv['products']->sortByDesc(fn ($p) => $p->qty_in + $p->qty_out)->take(12)->values();
        $byValue = $inv['products']->sortByDesc('value')->values();
        $valueItems = $byValue->take(5)->values()->map(fn ($p, $i) => ['label' => $p->name, 'value' => (int) $p->value, 'color' => [$C['teal'][1], $C['blue'][1], $C['violet'][1], $C['orange'][1], $C['pink'][1]][$i]])
            ->push(['label' => 'Other products', 'value' => (int) $byValue->slice(5)->sum('value'), 'color' => '#475569']);
        $lowCount = $inv['low']->count();
    @endphp
    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3"><x-kpi tone="teal" icon="safe2-fill" label="Stock value (at cost)" :value="$n($inv['value'])"/></div>
        <div class="col-6 col-xl-3"><x-kpi :tone="$lowCount ? 'red' : 'green'" icon="exclamation-triangle-fill" label="Items below minimum" :value="$lowCount"/></div>
        <div class="col-6 col-xl-3"><x-kpi tone="blue" icon="box-arrow-in-down" label="Units in (period)" :value="$n($inv['products']->sum('qty_in'))"/></div>
        <div class="col-6 col-xl-3"><x-kpi tone="orange" icon="box-arrow-up" label="Units out (period)" :value="$n($inv['products']->sum('qty_out'))"/></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-xl-8"><div class="chart-card">
            <div class="chart-title"><i class="bi bi-arrow-left-right"></i> Stock in vs out · most active products</div>
            <x-chart.bars :height="220" :labels="$moving->pluck('sku')" :series="[
                ['name' => 'In (received)', 'values' => $moving->pluck('qty_in'), 'from' => $C['blue'][0], 'to' => $C['blue'][1]],
                ['name' => 'Out (sold / issued)', 'values' => $moving->pluck('qty_out'), 'from' => $C['orange'][0], 'to' => $C['orange'][1]],
            ]"/>
        </div></div>
        <div class="col-xl-4"><div class="chart-card">
            <div class="chart-title"><i class="bi bi-pie-chart-fill"></i> Stock value by product</div>
            <x-chart.donut :center="$short($inv['value'])" sub="VND" :items="$valueItems" :format="$short"/>
        </div></div>
    </div>

    <div class="adm-card">
        <div class="table-responsive">
            <table class="table adm-table table-sm align-middle">
                <thead><tr><th>Product</th><th class="text-end">In</th><th class="text-end">Out</th><th class="text-end">Stock</th><th class="text-end">Min</th><th style="width:16%">Stock vs min</th><th class="text-end">Value</th></tr></thead>
                <tbody>
                    @foreach ($inv['products'] as $p)
                        @php $low = $p->stock_qty < $p->reorder_level; @endphp
                        <tr class="{{ $low ? 'text-warning' : '' }}"><td>{{ $p->sku }} · {{ $p->name }}</td><td class="text-end">{{ $p->qty_in }}</td><td class="text-end">{{ $p->qty_out }}</td>
                            <td class="text-end fw-semibold">{{ $p->stock_qty }}</td><td class="text-end">{{ $p->reorder_level }}</td>
                            <td>{!! $low ? $hbar($p->stock_qty, max(1, $p->reorder_level), '#b91c1c', '#f59e0b') : $hbar(1, 1, $C['green'][0], $C['green'][1]) !!}</td>
                            <td class="text-end">{{ $n($p->value) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

{{-- ======================= CHI PHÍ LƯƠNG ======================= --}}
@if ($tab === 'payroll')
    <form class="d-flex gap-2 mb-3" method="get"><input type="hidden" name="tab" value="payroll">
        <input class="form-control form-control-sm" style="max-width:8rem" type="number" name="year" value="{{ $year }}"><button class="btn btn-sm btn-outline-secondary">Show</button></form>
    <div class="row g-3 mb-3">
        <div class="col-md-4"><x-kpi tone="violet" icon="cash-coin" :label="'Payroll cost · '.$year" :value="$n($cost->sum('total'))"/></div>
        <div class="col-md-4"><x-kpi tone="blue" icon="calendar3" label="Months calculated" :value="$cost->count()"/></div>
        <div class="col-md-4"><x-kpi tone="teal" icon="people-fill" label="Average per month" :value="$n($cost->count() ? $cost->sum('total') / $cost->count() : 0)"/></div>
    </div>
    @if ($cost->isNotEmpty())
        <div class="chart-card mb-3">
            <div class="chart-title"><i class="bi bi-bar-chart-fill"></i> Net pay by month</div>
            <x-chart.bars :height="130" :labels="$cost->map(fn ($c) => sprintf('%02d/%d', $c->pay_month, $year))" :series="[
                ['name' => 'Net pay', 'values' => $cost->pluck('total'), 'from' => $C['violet'][0], 'to' => $C['pink'][1]],
            ]"/>
        </div>
    @endif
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

{{-- ======================= S&OP ======================= --}}
@if ($tab === 'sop')
    @php
        $weeks = collect($sop['weeks']);
        $nextUse = round($sop['forecast_play_hours'] * 100 / $sop['capacity_hours'], 1);
    @endphp
    <div class="adm-card p-3 mb-3 small">
        <strong>S&amp;OP (Sales &amp; Operations Planning)</strong> puts demand next to supply every week so the manager can balance them:
        sales and play time (demand) against stock received and machine hours (supply), then checks next week's plan.
    </div>
    <div class="row g-3 mb-3">
        <div class="col-xl-5"><div class="chart-card">
            <div class="chart-title"><i class="bi bi-arrow-left-right"></i> Food &amp; drinks · demand vs supply</div>
            <x-chart.bars :height="210" :labels="$weeks->pluck('label')" :series="[
                ['name' => 'Units sold (demand)', 'values' => $weeks->pluck('units_sold'), 'from' => $C['orange'][0], 'to' => $C['orange'][1]],
                ['name' => 'Units received (supply)', 'values' => $weeks->pluck('units_received'), 'from' => $C['blue'][0], 'to' => $C['blue'][1]],
            ]"/>
        </div></div>
        <div class="col-xl-4"><div class="chart-card">
            <div class="chart-title"><i class="bi bi-controller"></i> Play hours per week</div>
            <x-chart.bars :height="210" :labels="$weeks->pluck('label')" :series="[
                ['name' => 'Play hours', 'values' => $weeks->pluck('play_hours'), 'from' => $C['teal'][0], 'to' => $C['violet'][1]],
            ]"/>
        </div></div>
        <div class="col-xl-3"><div class="chart-card d-flex flex-column justify-content-center align-items-center gap-2">
            <x-chart.ring :percent="$nextUse" label="Next week machine use" :from="$C['teal'][0]" :to="$C['teal'][1]">{{ $n($sop['forecast_play_hours']) }} of {{ $n($sop['capacity_hours']) }} h</x-chart.ring>
        </div></div>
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
                <div class="small d-flex justify-content-between"><span>Expected utilisation</span><strong>{{ $nextUse }}%</strong></div>
            </div>
        </div>
    </div>
@endif
@endsection
