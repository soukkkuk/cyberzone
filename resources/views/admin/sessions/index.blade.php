@extends('layouts.admin')
@section('title', 'Sessions')

@php use App\Support\MachineStatus; use App\Support\PlanType; @endphp

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex flex-wrap gap-3 small">
        @foreach (MachineStatus::LABELS as $status => $label)
            <span><span class="badge text-bg-{{ MachineStatus::color($status) }}">&nbsp;</span> {{ $label }}</span>
        @endforeach
    </div>
    <span class="small text-muted">Estimates refresh every 15 s · <span id="floorUpdated">{{ now()->format('H:i:s') }}</span></span>
</div>

<div id="floor" data-url="{{ route('api.admin.floor') }}">
@foreach ($zones as $zone => $machines)
    <h2 class="h6 text-muted text-uppercase mt-3">{{ $zone }} zone</h2>
    <div class="row g-2">
        @foreach ($machines as $m)
            @php $s = $m->session; @endphp
            <div class="col-6 col-md-4 col-xl-3 col-xxl-2">
                <div class="adm-card p-2 h-100 border-start border-4 border-{{ MachineStatus::color($m->status) }}" data-code="{{ $m->code }}" data-status="{{ $m->status }}">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold">{{ $m->code }}</span>
                        <span class="badge text-bg-{{ MachineStatus::color($m->status) }}">{{ MachineStatus::label($m->status) }}</span>
                    </div>

                    @if ($m->next_booking)
                        <div class="small text-info mt-1"><i class="bi bi-calendar-event"></i> Booked {{ \Illuminate\Support\Carbon::parse($m->next_booking)->format('d/m H:i') }}</div>
                    @endif
                    @if ($s)
                        <div class="small mt-1 text-truncate">{{ $s->full_name ?? $s->guest_name }} @unless ($s->customer_id)<span class="text-muted">(guest)</span>@endunless</div>
                        <div class="small text-muted">{{ PlanType::short($s->plan_type) }} · from {{ substr($s->started_at, 11, 5) }}</div>
                        <div class="d-flex justify-content-between align-items-end mt-1">
                            <span class="font-monospace" data-started="{{ \Illuminate\Support\Carbon::parse($s->started_at)->toIso8601String() }}">--:--</span>
                            <span class="fw-semibold text-info" data-estimate>{{ number_format($m->quote['total_amount']) }}</span>
                        </div>
                        @can('session.close')
                            <a class="btn btn-sm btn-outline-light w-100 mt-2" href="{{ route('admin.sessions.end', $s->id) }}">End session</a>
                        @endcan
                    @elseif ($m->status === 'Available')
                        @can('session.open')
                            <a class="btn btn-sm btn-success w-100 mt-2" href="{{ route('admin.sessions.create', ['computer' => $m->code]) }}"><i class="bi bi-play-fill"></i> Open</a>
                        @endcan
                    @elseif ($m->status === 'Reserved')
                        <div class="small text-warning mt-1">Held for a web request</div>
                        @can('request.handle')
                            <a class="btn btn-sm btn-outline-warning w-100 mt-2" href="{{ route('admin.requests') }}">View requests</a>
                        @endcan
                    @else
                        <div class="small text-muted mt-1">Under maintenance</div>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@endforeach
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/admin-floor.js') }}"></script>
@endpush
