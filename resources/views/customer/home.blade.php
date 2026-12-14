@extends('layouts.customer')
@section('title', 'Home')

@section('content')
<section class="cz-hero mb-4">
    <div class="row align-items-center g-4">
        <div class="col-lg-7">
            <p class="text-uppercase small cz-accent fw-semibold mb-2">CyberZone Gaming Center</p>
            <h1 class="mb-3">Level Up <span>Your Game</span></h1>
            <p class="lead text-muted mb-4">High-refresh monitors, RTX power and snacks delivered to your seat. Open day and night.</p>
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-cz btn-lg" href="{{ route('machines') }}"><i class="bi bi-pc-display"></i> View machines</a>
                <a class="btn btn-cz-outline btn-lg" href="{{ route('pricing') }}">See pricing</a>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="row g-3">
                <div class="col-6"><div class="cz-card p-3">
                    <div class="cz-stat cz-accent">{{ $availableMachines }}/{{ $totalMachines }}</div>
                    <div class="small text-muted">Available now</div>
                </div></div>
                <div class="col-6"><div class="cz-card p-3">
                    <div class="cz-stat">24/7</div>
                    <div class="small text-muted">Always open</div>
                </div></div>
                @foreach ($zones as $zone)
                    <div class="col-6"><div class="cz-card p-3">
                        <div class="cz-stat">{{ $zone->machines }}</div>
                        <div class="small text-muted">{{ $zone->name }} machines</div>
                    </div></div>
                @endforeach
            </div>
        </div>
    </div>
</section>

@if ($customer)
    <h2 class="h5 cz-section-title mb-3">My account</h2>
    <div class="row g-3 mb-4">
        <div class="col-md-4"><div class="cz-card p-3 h-100">
            <div class="small text-muted">Member</div>
            <div class="h5 mb-0">{{ $customer->full_name }}</div>
            <div class="small text-muted">{{ $customer->customer_code }}</div>
        </div></div>
        <div class="col-md-4"><div class="tier-panel {{ \App\Support\TierStyle::css($customer->tier->code) }} p-3 h-100 d-flex align-items-center gap-3">
            <div class="tier-medal"><i class="bi bi-award-fill"></i></div>
            <div>
                <div class="small text-muted">Membership tier</div>
                <div class="tier-name fs-5 mt-0">{{ $customer->tier->name }}</div>
                <span class="tier-perk">{{ $customer->tier->discount_percent }}% off play time</span>
            </div>
        </div></div>
        <div class="col-md-4"><div class="cz-card p-3 h-100">
            <div class="small text-muted">Wallet balance</div>
            <div class="h5 mb-0 cz-accent">{{ number_format($customer->wallet?->balance ?? 0) }} VND</div>
            <a class="small cz-accent" href="{{ route('my.wallet') }}">Open wallet <i class="bi bi-arrow-right"></i></a>
        </div></div>
    </div>
@endif

<h2 class="h5 cz-section-title mb-3">Our zones</h2>
<div class="row g-3">
    @foreach ($zones as $zone)
        <div class="col-md-6"><div class="cz-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-start mb-2">
                <h3 class="h4 mb-0">{{ $zone->name }}</h3>
                @isset($hourly[$zone->id])
                    <span class="badge text-bg-success fs-6">{{ number_format($hourly[$zone->id]->price) }} VND/hour</span>
                @endisset
            </div>
            <p class="text-muted mb-0">{{ $zone->description }}</p>
        </div></div>
    @endforeach
</div>

@guest
    <div class="cz-card p-4 mt-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="h5 mb-1">Become a member</div>
            <div class="text-muted small">Top up your wallet, request a machine and order food from your seat.</div>
        </div>
        <a class="btn btn-cz" href="{{ route('register') }}">Create free account</a>
    </div>
@endguest
@endsection
