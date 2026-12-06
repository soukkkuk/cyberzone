@extends('layouts.admin')
@section('title', 'End session')

@php
    use App\Support\PlanType;
    $h = intdiv($q['elapsed_seconds'], 3600);
    $m = intdiv($q['elapsed_seconds'] % 3600, 60);
@endphp

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-7 col-xl-5">
        <a class="small text-muted text-decoration-none" href="{{ route('admin.sessions') }}"><i class="bi bi-arrow-left"></i> Back</a>
        <div class="adm-card p-4 mt-2">
            <h2 class="h4 mb-1">End {{ $s->session_code }} · {{ $s->computer_code }}</h2>
            <p class="text-muted small">{{ $s->full_name ?? $s->guest_name.' (guest)' }} · {{ PlanType::short($s->plan_type) }} · started {{ substr($s->started_at, 11, 5) }} · played {{ $h }}h {{ $m }}m</p>

            @error('session') <div class="alert alert-danger">{{ $message }}</div> @enderror

            <table class="table adm-table mb-3">
                <tbody>
                    @if ($s->plan_type !== 'Hourly')
                        <tr><td>Combo (prepaid)</td><td class="text-end">{{ number_format($q['combo_price']) }}</td></tr>
                        <tr><td>Overtime: {{ $q['overtime_blocks'] }} × 15 min</td><td class="text-end">{{ number_format($q['time_charge']) }}</td></tr>
                    @else
                        <tr><td>Play time: {{ $q['billed_minutes'] / 15 }} × 15 min × {{ number_format(intdiv($s->hourly_rate, 4)) }}</td><td class="text-end">{{ number_format($q['time_charge']) }}</td></tr>
                    @endif
                    <tr><td>Food &amp; drinks</td><td class="text-end">{{ number_format($q['product_amount']) }}</td></tr>
                    <tr><td>Member discount ({{ $s->discount_percent }}% of play time)</td><td class="text-end">−{{ number_format($q['discount_amount']) }}</td></tr>
                    <tr class="fs-5 fw-bold"><td>Total</td><td class="text-end">{{ number_format($q['total_amount']) }} VND</td></tr>
                </tbody>
            </table>
            <p class="small text-muted">The amount is recalculated at the moment you confirm. The machine becomes available immediately; the invoice stays unpaid until it is collected.</p>

            @if ($openOrders->isNotEmpty())
                <div class="alert alert-warning">
                    <strong>Food orders not finished:</strong>
                    {{ $openOrders->map(fn ($o) => $o->order_code.' ('.$o->status.', '.number_format($o->total_amount).')')->implode(', ') }}.
                    Deliver or cancel them before ending the session.
                    <a class="alert-link" href="{{ route('admin.orders') }}">Go to orders</a>
                </div>
            @else
                <form method="post" action="{{ route('admin.sessions.end', $s->id) }}">
                    @csrf
                    <button class="btn btn-danger btn-lg w-100" onclick="this.disabled=true; this.form.submit();"><i class="bi bi-stop-fill"></i> Confirm end session</button>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection
