@extends('layouts.customer')
@section('title', 'Machines')

@php use App\Support\MachineStatus; @endphp

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
        <h1 class="h3 fw-bold mb-1">Machines</h1>
        <p class="text-muted mb-0 small">Live status, refreshed every 10 seconds. Last update: <span id="lastUpdated">{{ now()->format('H:i:s') }}</span></p>
        @guest
            <p class="small mb-0 mt-1"><a class="cz-accent" href="{{ route('login') }}">Log in</a> as a member to request a machine.</p>
        @endguest
    </div>
    <div class="d-flex flex-wrap gap-3 small">
        @foreach (MachineStatus::LABELS as $status => $label)
            <span><span class="pc-dot status-{{ $status }}"></span>{{ $label }}: <strong data-count="{{ $status }}">{{ $counts[$status] ?? 0 }}</strong></span>
        @endforeach
    </div>
</div>

<div id="machineBoard" data-url="{{ route('api.machines') }}">
    @foreach ($zones as $zone => $machines)
        <h2 class="h5 cz-section-title mt-4 mb-1">{{ $zone }} zone</h2>
        <p class="small text-muted mb-3">{{ $machines->first()->cpu }} · {{ $machines->first()->ram_gb }} GB RAM · {{ $machines->first()->vga }} · {{ $machines->first()->monitor }}</p>
        <div class="row g-2">
            @foreach ($machines as $pc)
                <div class="col-6 col-sm-4 col-md-3 col-lg-2">
                    <div class="pc-tile status-{{ $pc->status }}" data-code="{{ $pc->code }}">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="pc-code">{{ $pc->code }}</span>
                            <i class="bi bi-pc-display text-muted"></i>
                        </div>
                        <div class="small mt-1"><span class="pc-dot status-{{ $pc->status }}"></span><span class="pc-status">{{ MachineStatus::label($pc->status) }}</span></div>
                        <div class="pc-mine small cz-accent fw-semibold mt-1" @unless ($pc->mine) hidden @endunless><i class="bi bi-star-fill"></i> Your request</div>
                        @if ($canRequest)
                            <a class="pc-request btn btn-sm btn-cz w-100 mt-2" href="{{ route('my.requests.create', $pc->code) }}" @if ($pc->status !== 'Available') hidden @endif>Request</a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endforeach
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/machines.js') }}"></script>
@endpush
