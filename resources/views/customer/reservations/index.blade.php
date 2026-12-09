@extends('layouts.customer')
@section('title', 'Book a machine')

@php $colors = ['Booked' => 'info', 'Used' => 'success', 'Cancelled' => 'secondary', 'NoShow' => 'danger']; @endphp

@section('content')
<h1 class="h3 fw-bold mb-1">Book a machine in advance</h1>
<p class="text-muted small">Up to {{ $rules['days'] }} days ahead, at least {{ $rules['lead'] }} minutes before, {{ $rules['min'] }}–{{ $rules['max'] }} hours. No deposit.
    The machine is kept for you from 30 minutes before; if you are more than {{ $rules['grace'] }} minutes late the booking is cancelled.
    Two missed bookings in 30 days block booking for 7 days. You pay for the time you actually play.</p>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="cz-card p-4">
            @if ($blockReason)
                <div class="alert alert-warning mb-0">{{ $blockReason }}</div>
            @else
                @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
                <form method="post" action="{{ route('my.reservations.store') }}">
                    @csrf
                    <label class="form-label" for="computer_id">Machine</label>
                    <select class="form-select mb-3" id="computer_id" name="computer_id">
                        @foreach ($computers as $c)<option value="{{ $c->id }}" @selected(old('computer_id') == $c->id)>{{ $c->code }} · {{ $c->zone }}</option>@endforeach
                    </select>
                    <label class="form-label" for="reserved_from">Start</label>
                    <input class="form-control mb-3" type="datetime-local" id="reserved_from" name="reserved_from" step="900"
                           min="{{ $earliest->format('Y-m-d\TH:i') }}" max="{{ $latest->format('Y-m-d\TH:i') }}"
                           value="{{ old('reserved_from', now()->addHours(2)->startOfHour()->format('Y-m-d\TH:i')) }}" required>
                    <div class="form-text mb-3" style="margin-top:-.75rem">Earliest {{ $earliest->format('d/m H:i') }} · times on :00, :15, :30 or :45.</div>
                    <label class="form-label" for="hours">Hours</label>
                    <select class="form-select mb-3" id="hours" name="hours">
                        @for ($h = $rules['min']; $h <= $rules['max']; $h++)<option value="{{ $h }}" @selected(old('hours', 2) == $h)>{{ $h }} hour{{ $h > 1 ? 's' : '' }}</option>@endfor
                    </select>
                    <button class="btn btn-cz w-100">Book</button>
                </form>
            @endif
        </div>

        @if ($taken->isNotEmpty())
            <div class="cz-card p-3 mt-3">
                <h2 class="h6">Already booked</h2>
                @foreach ($taken as $code => $slots)
                    <div class="small"><strong>{{ $code }}</strong>: {{ $slots->map(fn ($s) => substr($s->reserved_from, 5, 11).'–'.substr($s->reserved_to, 11, 5))->implode(', ') }}</div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="col-lg-7">
        <div class="cz-card">
            <div class="table-responsive">
                <table class="table cz-table mb-0 align-middle">
                    <thead><tr><th>Machine</th><th>Time</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($mine as $r)
                            <tr>
                                <td class="fw-semibold">{{ $r->code }}</td>
                                <td>{{ substr($r->reserved_from, 0, 16) }} → {{ substr($r->reserved_to, 11, 5) }}</td>
                                <td><span class="badge text-bg-{{ $colors[$r->status] }}">{{ $r->status === 'NoShow' ? 'Missed' : $r->status }}</span></td>
                                <td class="text-end">
                                    @if ($r->status === 'Booked' && $r->reserved_from > now())
                                        <form method="post" action="{{ route('my.reservations.cancel', $r->id) }}" onsubmit="return confirm('Cancel this booking?');">
                                            @csrf<button class="btn btn-sm btn-outline-danger">Cancel</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted text-center py-4">No bookings yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
