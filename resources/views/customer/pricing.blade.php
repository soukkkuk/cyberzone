@extends('layouts.customer')
@section('title', 'Pricing')

@php
    use App\Support\PlanType;
    $hhmm = fn ($t) => substr($t, 0, 5);
    $planStyle = [
        'MorningCombo' => ['class' => 'plan-morning', 'icon' => 'bi-sun-fill'],
        'NightCombo' => ['class' => 'plan-evening', 'icon' => 'bi-moon-stars-fill'],
    ];
    // màu huy chương theo mã hạng; hạng mới (nếu có) dùng màu mặc định
    $tierStyle = ['BRONZE' => 'tier-bronze', 'SILVER' => 'tier-silver', 'GOLD' => 'tier-gold'];
    $maxDiscount = $tiers->max('discount_percent');
@endphp

@section('content')
{{-- Đầu trang --}}
<section class="price-hero mb-4">
    <h1 class="fw-bold mb-1">Pricing</h1>
    <p class="text-muted mb-3">Prices in VND. Hourly play is billed in {{ $blockMinutes }}-minute blocks, rounded up.</p>
    <div class="d-flex flex-wrap gap-2">
        <span class="price-chip"><i class="bi bi-stopwatch"></i> Pay only for {{ $blockMinutes }}-minute blocks you use</span>
        <span class="price-chip chip-amber"><i class="bi bi-lightning-charge-fill"></i> Combos: {{ $comboHours }} hours, prepaid, cheaper</span>
        <span class="price-chip chip-gold"><i class="bi bi-award-fill"></i> Members save up to {{ $maxDiscount }}% on play time</span>
    </div>
</section>

{{-- Hai khu máy --}}
<div class="row g-4 mb-4">
    @foreach ($zones as $zone)
        <div class="col-lg-6">
            <div class="zone-card zone-{{ strtolower($zone->code) }} h-100">
                <div class="d-flex justify-content-between align-items-start mb-1">
                    <h2 class="h3 fw-bold mb-0"><i class="bi {{ $zone->code === 'STREAM' ? 'bi-broadcast' : 'bi-controller' }} zone-icon"></i> {{ $zone->name }}</h2>
                    <span class="zone-badge">{{ $zone->code === 'STREAM' ? 'Streaming zone' : 'Standard zone' }}</span>
                </div>
                <p class="small text-muted mb-3">{{ $zone->description }}</p>

                @if ($zone->hourly)
                    <div class="plan-hourly mb-3">
                        <div class="d-flex align-items-center gap-3">
                            <span class="plan-icon"><i class="bi bi-clock-fill"></i></span>
                            <div class="flex-grow-1">
                                <div class="fw-semibold">{{ PlanType::label('Hourly') }}</div>
                                <div class="small text-muted">{{ number_format(intdiv($zone->hourly->price * $blockMinutes, 60)) }} VND per {{ $blockMinutes }} minutes</div>
                            </div>
                            <div class="text-end">
                                <span class="price-big">{{ number_format($zone->hourly->price) }}</span><span class="text-muted">/hour</span>
                                <div><span class="pill pill-on">Always available</span></div>
                            </div>
                        </div>
                    </div>
                @endif

                <div class="row g-3">
                    @foreach ($zone->combos as $plan)
                        @php $style = $planStyle[$plan->plan_type] ?? ['class' => '', 'icon' => 'bi-box']; @endphp
                        <div class="col-sm-6">
                            <div class="plan-combo {{ $style['class'] }} h-100 @unless ($plan->available) is-closed @endunless">
                                @if ($plan->id === $zone->best_id && $plan->saving_percent > 0)
                                    <span class="ribbon"><i class="bi bi-star-fill"></i> Best value</span>
                                @endif
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <span class="plan-icon"><i class="bi {{ $style['icon'] }}"></i></span>
                                    <div>
                                        <div class="fw-semibold">{{ PlanType::label($plan->plan_type) }}</div>
                                        <span class="badge text-bg-dark border">{{ $comboHours }} hours</span>
                                    </div>
                                </div>
                                <div class="price-big">{{ number_format($plan->price) }}</div>
                                @if ($plan->saving_percent > 0)
                                    <div class="small mb-2">
                                        <span class="save-tag">Save {{ $plan->saving_percent }}%</span>
                                        <span class="text-muted text-decoration-line-through ms-1">{{ number_format($plan->hourly_equivalent) }}</span>
                                    </div>
                                @endif
                                <div class="small text-muted"><i class="bi bi-calendar2-week"></i> Start between {{ $hhmm($plan->window_start) }} and {{ $plan->last_start }}</div>
                                <div class="mt-2">
                                    @if ($plan->available)
                                        <span class="pill pill-on"><i class="bi bi-circle-fill"></i> Available now</span>
                                    @else
                                        <span class="pill pill-off"><i class="bi bi-hourglass-split"></i> Opens at {{ $hhmm($plan->window_start) }}</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="row g-4">
    {{-- Quy định combo --}}
    <div class="col-lg-5">
        <div class="cz-card p-4 h-100">
            <h2 class="h5 mb-3"><i class="bi bi-info-circle-fill text-info"></i> Combo rules</h2>
            <ul class="rule-list mb-0">
                <li><i class="bi bi-credit-card-2-front-fill"></i> Every combo covers {{ $comboHours }} hours of play and is paid before the session starts.</li>
                <li><i class="bi bi-hourglass-top"></i> The {{ $comboHours }} hours must fit inside the combo time window, so a combo can only start until the time shown above.</li>
                <li><i class="bi bi-plus-circle-fill"></i> Play time beyond {{ $comboHours }} hours is charged at the hourly price.</li>
                <li><i class="bi bi-lock-fill"></i> Combos cannot be changed during a session and are not refundable.</li>
            </ul>
        </div>
    </div>

    {{-- Hạng thành viên --}}
    <div class="col-lg-7">
        <div class="cz-card p-4 h-100">
            <h2 class="h5 mb-1"><i class="bi bi-trophy-fill text-warning"></i> Member tiers</h2>
            <p class="small text-muted mb-3">Your tier rises automatically with the total money you top up. The discount applies to play time only, not to food and drinks.</p>
            <div class="row g-3">
                @foreach ($tiers as $tier)
                    @php $mine = $myTierId && (int) $myTierId === (int) $tier->id; @endphp
                    <div class="col-sm-4">
                        <div class="tier-card {{ $tierStyle[$tier->code] ?? 'tier-default' }} h-100 @if ($mine) is-mine @endif">
                            @if ($mine)<span class="ribbon ribbon-mine">Your tier</span>@endif
                            <div class="tier-medal"><i class="bi bi-award-fill"></i></div>
                            <div class="tier-name">{{ $tier->name }}</div>
                            <div class="tier-discount">{{ $tier->discount_percent }}%</div>
                            <div class="small text-muted">off play time</div>
                            <hr class="my-2 border-secondary-subtle">
                            <div class="small">{{ $tier->min_total_topup > 0 ? 'From '.number_format($tier->min_total_topup).' VND topped up' : 'Every new member' }}</div>
                        </div>
                    </div>
                @endforeach
            </div>
            @if ($myTopup !== null)
                <p class="small text-muted mt-3 mb-0">You have topped up {{ number_format($myTopup) }} VND. <a class="cz-accent" href="{{ route('my.wallet') }}">See your progress</a></p>
            @else
                <p class="small text-muted mt-3 mb-0"><a class="cz-accent" href="{{ route('register') }}">Become a member</a> to start at Bronze and earn loyalty points.</p>
            @endif
        </div>
    </div>
</div>
@endsection
