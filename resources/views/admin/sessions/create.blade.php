@extends('layouts.admin')
@section('title', 'Open session')

@php
    use App\Support\PlanType;
    $hhmm = fn ($t) => substr($t, 0, 5);
    $booking = $booking ?? null;
    $defaultPlan = old('plan_type', $playRequest && $plans->firstWhere('plan_type', $playRequest->plan_type)?->available ? $playRequest->plan_type : 'Hourly');
@endphp

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-8 col-xl-6">
        <a class="small text-muted text-decoration-none" href="{{ $booking ? route('admin.reservations') : ($playRequest ? route('admin.requests') : route('admin.sessions')) }}"><i class="bi bi-arrow-left"></i> Back</a>

        <div class="adm-card p-4 mt-2">
            @if (! $computer)
                {{-- Bước 1: chọn máy --}}
                <h2 class="h5">Choose an available machine</h2>
                <form method="get" action="{{ route('admin.sessions.create') }}" class="d-flex gap-2">
                    <select class="form-select" name="computer" required>
                        @foreach ($available as $code)<option>{{ $code }}</option>@endforeach
                    </select>
                    <button class="btn btn-primary">Next</button>
                </form>
            @else
                <h2 class="h4 mb-1">{{ $playRequest ? 'Approve request & start' : 'Open session' }} · {{ $computer->code }}</h2>
                <p class="small text-muted">Current status: {{ $computer->status }}</p>
                @if ($holding && ! $booking)
                    <div class="alert alert-warning small">
                        <i class="bi bi-exclamation-triangle"></i> Held for the booking of {{ $holding->full_name }} at {{ substr($holding->reserved_from, 11, 5) }}.
                        Only that member can start here now (use the Bookings page).
                    </div>
                @endif

                @if ($errors->has('session'))<div class="alert alert-danger">{{ $errors->first('session') }}</div>@endif
                @if ($errors->has('computer'))<div class="alert alert-danger">{{ $errors->first('computer') }}</div>@endif

                <form method="post" action="{{ route('admin.sessions.store') }}" id="openForm">
                    @csrf
                    <input type="hidden" name="computer" value="{{ $computer->code }}">

                    @if ($booking)
                        <input type="hidden" name="reservation_id" value="{{ $booking->id }}">
                        <div class="alert alert-info">
                            <i class="bi bi-calendar-event"></i> Booking for <strong>{{ $booking->full_name }}</strong> ({{ $booking->customer_code }} · {{ $booking->phone }}) ·
                            {{ $booking->tier_name }} {{ $booking->discount_percent }}% ·
                            {{ substr($booking->reserved_from, 11, 5) }}–{{ substr($booking->reserved_to, 11, 5) }}
                        </div>
                    @elseif ($playRequest)
                        <input type="hidden" name="request_id" value="{{ $playRequest->id }}">
                        <div class="alert alert-info">
                            <strong>{{ $playRequest->full_name }}</strong> ({{ $playRequest->customer_code }} · {{ $playRequest->phone }}) ·
                            {{ $playRequest->tier_name }} {{ $playRequest->discount_percent }}% ·
                            requested {{ PlanType::short($playRequest->plan_type) }}
                        </div>
                    @else
                        <div class="mb-3">
                            <label class="form-label" for="member">Member (phone, code or email)</label>
                            <input class="form-control @error('member') is-invalid @enderror" id="member" name="member" value="{{ old('member') }}" placeholder="e.g. 0911000001 or CUS0001">
                            @error('member') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="guest_name">…or walk-in guest name</label>
                            <input class="form-control" id="guest_name" name="guest_name" value="{{ old('guest_name') }}" maxlength="100" placeholder="Leave empty for members">
                            <div class="form-text">Walk-in guests pay by cash and get no member discount.</div>
                        </div>
                    @endif

                    <label class="form-label">Package</label>
                    <div class="d-grid gap-2 mb-2">
                        @foreach ($plans as $plan)
                            <label class="adm-card p-2 px-3 d-flex align-items-center gap-3 @unless ($plan->available) opacity-50 @endunless">
                                <input class="form-check-input mt-0" type="radio" name="plan_type" value="{{ $plan->plan_type }}" data-combo="{{ $plan->plan_type !== 'Hourly' ? 1 : 0 }}"
                                       @checked($defaultPlan === $plan->plan_type) @disabled(! $plan->available)>
                                <span class="flex-grow-1">
                                    {{ PlanType::label($plan->plan_type) }}
                                    <span class="d-block small text-muted">
                                        @if ($plan->plan_type === 'Hourly') Billed in 15-minute blocks when the session ends
                                        @else {{ $comboHours }} h, prepaid now · start {{ $hhmm($plan->window_start) }}–{{ $plan->last_start }} @endif
                                    </span>
                                </span>
                                <span class="fw-semibold">{{ number_format($plan->price) }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('plan_type') <div class="text-danger small mb-2">{{ $message }}</div> @enderror

                    <div id="prepayBox" class="adm-card p-3 mb-3">
                        <div class="fw-semibold mb-2">Combo prepayment</div>
                        <div class="d-flex gap-3 mb-2">
                            @can('payment.cash')
                                <label><input class="form-check-input" type="radio" name="prepay_method" value="Cash" @checked(old('prepay_method', 'Cash') === 'Cash')> Cash</label>
                            @endcan
                            @can('payment.wallet')
                                <label><input class="form-check-input" type="radio" name="prepay_method" value="Wallet" @checked(old('prepay_method') === 'Wallet')> Member wallet (PIN)</label>
                            @endcan
                        </div>
                        <input class="form-control @error('pin') is-invalid @enderror" name="pin" inputmode="numeric" maxlength="6" placeholder="Customer types the 6-digit wallet PIN" autocomplete="off">
                        @error('pin') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        @error('prepay_method') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                    </div>

                    <button class="btn btn-success btn-lg w-100" onclick="this.disabled=true; this.form.submit();"><i class="bi bi-play-fill"></i> Start session</button>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    // Chỉ hiện ô trả trước khi chọn combo
    (function () {
        const box = document.getElementById('prepayBox');
        if (!box) return;
        function sync() {
            const checked = document.querySelector('input[name="plan_type"]:checked');
            box.hidden = !checked || checked.dataset.combo !== '1';
        }
        document.querySelectorAll('input[name="plan_type"]').forEach(function (r) { r.addEventListener('change', sync); });
        sync();
    })();
</script>
@endpush
