@extends('layouts.admin')
@section('title', 'Dashboard')

@section('content')
@if ($checkinCode !== null)
    <div class="row g-3 mb-3">
        <div class="col-md-6">
            <div class="adm-card p-3 h-100 d-flex justify-content-between align-items-center">
                <div>
                    <div class="small text-muted">Today's check-in code · {{ now()->format('d/m/Y') }}</div>
                    <div class="adm-kpi font-monospace" style="letter-spacing:.3em">{{ $checkinCode }}</div>
                    <div class="small text-muted">Show this to members at the counter. It changes at midnight.</div>
                </div>
                <div class="adm-kpi-icon bg-info-subtle text-info"><i class="bi bi-qr-code"></i></div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="adm-card p-3 h-100 d-flex justify-content-between align-items-center">
                <div>
                    <div class="small text-muted">Pending machine requests</div>
                    <div class="adm-kpi">{{ $pendingRequests }}</div>
                    <a class="small" href="{{ route('admin.requests') }}">Handle requests <i class="bi bi-arrow-right"></i></a>
                </div>
                <div class="adm-kpi-icon bg-warning-subtle text-warning"><i class="bi bi-hourglass-split"></i></div>
            </div>
        </div>
    </div>
@endif

@if ($money !== null)
    @php $max7 = max(1, $money['last7']->max()); @endphp
    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="adm-card p-3 h-100">
                <div class="small text-muted">Revenue today</div>
                <div class="adm-kpi text-success">{{ number_format($money['today']) }}</div>
                <div class="small text-muted">Yesterday {{ number_format($money['yesterday']) }} · this month {{ number_format($money['month']) }}</div>
            </div>
        </div>
        <div class="col-md-8">
            <div class="adm-card p-3 h-100">
                <div class="small text-muted mb-2">Revenue, last 7 days</div>
                <div class="d-flex align-items-end gap-2" style="height:4.5rem">
                    @for ($i = 6; $i >= 0; $i--)
                        @php $d = today()->subDays($i)->toDateString(); $v = (int) ($money['last7'][$d] ?? 0); @endphp
                        <div class="flex-grow-1 text-center" title="{{ $d }}: {{ number_format($v) }}">
                            <div class="bg-success rounded-top mx-auto" style="height:{{ max(2, round($v * 56 / $max7)) }}px; width:70%"></div>
                            <div class="small text-muted">{{ today()->subDays($i)->format('d/m') }}</div>
                        </div>
                    @endfor
                </div>
            </div>
        </div>
    </div>
@endif

@if ($ops !== null)
    <div class="row g-3 mb-3">
        @foreach ([
            ['Active sessions', $ops['active_sessions'], 'bi-joystick', 'primary', 'admin.sessions'],
            ['Sessions started today', $ops['sessions_today'], 'bi-calendar-check', 'info', 'admin.sessions'],
            ['Food orders to do', $ops['open_orders'], 'bi-cup-hot', 'warning', 'admin.orders'],
            ['Unpaid invoices', $ops['unpaid'].' · '.number_format($ops['unpaid_amount']), 'bi-receipt', 'danger', 'admin.invoices'],
            ['Products below minimum', $ops['low_stock'], 'bi-box', 'warning', 'admin.products'],
        ] as [$label, $value, $icon, $color, $route])
            <div class="col-6 col-xl">
                <div class="adm-card p-3 h-100">
                    <div class="d-flex justify-content-between"><span class="small text-muted">{{ $label }}</span><i class="bi {{ $icon }} text-{{ $color }}"></i></div>
                    <div class="h4 mb-0 mt-1">{{ $value }}</div>
                </div>
            </div>
        @endforeach
    </div>
@endif

@if ($machineStats !== null)
    <div class="row g-3 mb-4">
        @foreach (\App\Support\MachineStatus::COLORS as $status => $color)
            <div class="col-6 col-xl-3">
                <div class="adm-card p-3 d-flex justify-content-between align-items-center">
                    <div>
                        <div class="small text-muted">{{ \App\Support\MachineStatus::label($status) }}</div>
                        <div class="adm-kpi">{{ $machineStats[$status] ?? 0 }}</div>
                    </div>
                    <div class="adm-kpi-icon bg-{{ $color }}-subtle text-{{ $color }}"><i class="bi bi-pc-display"></i></div>
                </div>
            </div>
        @endforeach
    </div>
@endif

<div class="adm-card p-3">
    <h2 class="h6">Your permissions ({{ count(auth()->user()->permissionCodes()) }})</h2>
    <div class="d-flex flex-wrap gap-1">
        @foreach (auth()->user()->permissionCodes() as $code)
            <span class="badge text-bg-dark border border-secondary-subtle fw-normal">{{ $code }}</span>
        @endforeach
    </div>
</div>
@endsection
