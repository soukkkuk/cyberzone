@extends('layouts.customer')
@section('title', 'Request '.$computer->code)

@php
    $hhmm = fn ($t) => substr($t, 0, 5);
    $firstAvailable = $plans->firstWhere('available', true)?->plan_type;
@endphp

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-7">
        <a class="small text-muted text-decoration-none" href="{{ route('machines') }}"><i class="bi bi-arrow-left"></i> Back to machines</a>
        <div class="cz-card p-4 mt-2">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div>
                    <h1 class="h3 fw-bold mb-0">Request {{ $computer->code }}</h1>
                    <div class="text-muted small">{{ $computer->type->name }} zone · {{ $computer->cpu }} · {{ $computer->ram_gb }} GB · {{ $computer->vga }}</div>
                </div>
                <span class="badge text-bg-{{ \App\Support\MachineStatus::color($computer->status) }}">{{ \App\Support\MachineStatus::label($computer->status) }}</span>
            </div>

            @if ($blockReason)
                <div class="alert alert-warning mb-0">{{ $blockReason }}</div>
            @elseif ($computer->status !== 'Available')
                <div class="alert alert-warning mb-0">This machine is not available right now. Please pick another one.</div>
            @else
                @error('request') <div class="alert alert-danger">{{ $message }}</div> @enderror

                <form method="post" action="{{ route('my.requests.store') }}">
                    @csrf
                    <input type="hidden" name="computer" value="{{ $computer->code }}">

                    <label class="form-label fw-semibold">Package</label>
                    <div class="d-grid gap-2 mb-3">
                        @foreach ($plans as $plan)
                            <label class="cz-card p-3 d-flex align-items-center gap-3 @unless ($plan->available) opacity-50 @endunless">
                                <input class="form-check-input mt-0" type="radio" name="plan_type" value="{{ $plan->plan_type }}"
                                       @checked(old('plan_type', $firstAvailable) === $plan->plan_type) @disabled(! $plan->available)>
                                <span class="flex-grow-1">
                                    <span class="fw-semibold">{{ \App\Support\PlanType::label($plan->plan_type) }}</span>
                                    <span class="d-block small text-muted">
                                        @if ($plan->plan_type === 'Hourly')
                                            Pay when you finish, billed in 15-minute blocks
                                        @else
                                            {{ $comboHours }} hours, paid at the counter before you start · start {{ $hhmm($plan->window_start) }}–{{ $plan->last_start }}
                                            @unless ($plan->available) · not available now @endunless
                                        @endif
                                    </span>
                                </span>
                                <span class="fw-bold cz-accent text-nowrap">{{ number_format($plan->price) }}@if ($plan->plan_type === 'Hourly')<span class="small text-muted fw-normal">/h</span>@endif</span>
                            </label>
                        @endforeach
                    </div>
                    @error('plan_type') <div class="text-danger small mb-3">{{ $message }}</div> @enderror

                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="checkin_code">Check-in code</label>
                        <input class="form-control form-control-lg @error('checkin_code') is-invalid @enderror" id="checkin_code" name="checkin_code"
                               inputmode="numeric" maxlength="6" placeholder="6 digits" autocomplete="off" required>
                        @error('checkin_code') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        <div class="form-text">The code is shown at the counter. It proves you are at CyberZone.</div>
                    </div>

                    <div class="alert alert-secondary small">
                        <i class="bi bi-clock"></i> {{ $computer->code }} will be held for you for <strong>{{ $holdMinutes }} minutes</strong>.
                        A staff member will confirm and start your session.
                    </div>
                    <button class="btn btn-cz btn-lg w-100">Send request</button>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection
