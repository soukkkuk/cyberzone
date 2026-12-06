@extends('layouts.customer')
@section('title', 'Pricing')

@php
    use App\Support\PlanType;
    $hhmm = fn ($t) => substr($t, 0, 5);
@endphp

@section('content')
<h1 class="h3 fw-bold mb-1">Pricing</h1>
<p class="text-muted mb-4">Prices in VND. Hourly play is billed in {{ $blockMinutes }}-minute blocks, rounded up.</p>

<div class="row g-3 mb-4">
    @foreach ($zones as $zoneName => $plans)
        <div class="col-lg-6">
            <div class="cz-card p-4 h-100">
                <h2 class="h4 mb-1">{{ $zoneName }}</h2>
                <p class="small text-muted">{{ $plans->first()->type_description }}</p>
                <table class="table cz-table mb-0 align-middle">
                    <tbody>
                        @foreach ($plans as $plan)
                            <tr>
                                <td>
                                    <div class="fw-semibold">
                                        {{ PlanType::label($plan->plan_type) }}
                                        @if ($plan->plan_type !== 'Hourly')
                                            <span class="badge text-bg-secondary fw-normal">{{ $comboHours }} hours</span>
                                            @if ($plan->available) <span class="badge text-bg-success fw-normal">Available now</span> @endif
                                        @endif
                                    </div>
                                    @if ($plan->plan_type === 'Hourly')
                                        <div class="small text-muted">{{ number_format(intdiv($plan->price * $blockMinutes, 60)) }} VND per {{ $blockMinutes }} minutes</div>
                                    @else
                                        <div class="small text-muted">Start between {{ $hhmm($plan->window_start) }} and {{ $plan->last_start }}</div>
                                    @endif
                                </td>
                                <td class="text-end fs-5 fw-bold cz-accent text-nowrap">
                                    {{ number_format($plan->price) }}@if ($plan->plan_type === 'Hourly')<span class="fs-6 text-muted fw-normal">/hour</span>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="cz-card p-4 h-100">
            <h2 class="h5 mb-3">Combo rules</h2>
            <ul class="text-muted mb-0">
                <li>Every combo covers {{ $comboHours }} hours of play and is paid before the session starts.</li>
                <li>The {{ $comboHours }} hours must fit inside the combo time window, so a combo can only start until the time shown above.</li>
                <li>Play time beyond {{ $comboHours }} hours is charged at the hourly price.</li>
                <li>Combos cannot be changed during a session and are not refundable.</li>
            </ul>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="cz-card p-4 h-100">
            <h2 class="h5 mb-3">Member tiers</h2>
            <table class="table cz-table mb-2">
                <thead><tr><th>Tier</th><th>Total top-up from</th><th class="text-end">Play time discount</th></tr></thead>
                <tbody>
                    @foreach ($tiers as $tier)
                        <tr>
                            <td class="fw-semibold">{{ $tier->name }}</td>
                            <td>{{ number_format($tier->min_total_topup) }}</td>
                            <td class="text-end cz-accent fw-semibold">{{ $tier->discount_percent }}%</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="small text-muted mb-0">The discount applies to play time only, not to food and drinks.</p>
        </div>
    </div>
</div>
@endsection
