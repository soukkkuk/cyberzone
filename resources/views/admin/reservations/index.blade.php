@extends('layouts.admin')
@section('title', 'Bookings')

@php $colors = ['Used' => 'success', 'Cancelled' => 'secondary', 'NoShow' => 'danger']; @endphp

@section('content')
<p class="small text-muted">A machine is held for its booking from 30 minutes before the start. If the member is more than 15 minutes late, the booking becomes NoShow automatically.</p>

<h2 class="h6 text-muted text-uppercase">Upcoming</h2>
<div class="row g-2 mb-4">
    @forelse ($upcoming as $r)
        <div class="col-md-6 col-xl-4">
            <div class="adm-card p-3 h-100">
                <div class="d-flex justify-content-between">
                    <div><span class="h5">{{ $r->code }}</span> <span class="small text-muted">{{ substr($r->reserved_from, 0, 16) }} → {{ substr($r->reserved_to, 11, 5) }}</span></div>
                    @if ($r->can_start)<span class="badge text-bg-warning align-self-start">Machine held</span>@endif
                </div>
                <div class="small">{{ $r->full_name }} · {{ $r->customer_code }} · {{ $r->phone }}</div>
                <div class="d-flex gap-2 mt-2">
                    @if ($r->can_start)
                        @can('session.open')<a class="btn btn-sm btn-success" href="{{ route('admin.sessions.create', ['reservation' => $r->id]) }}"><i class="bi bi-play-fill"></i> Member arrived · start</a>@endcan
                    @endif
                    <form method="post" action="{{ route('admin.reservations.cancel', $r->id) }}" onsubmit="return confirm('Cancel this booking?');">
                        @csrf<button class="btn btn-sm btn-outline-danger">Cancel</button>
                    </form>
                </div>
            </div>
        </div>
    @empty
        <div class="col-12"><div class="adm-card p-3 text-muted small">No upcoming bookings.</div></div>
    @endforelse
</div>

<h2 class="h6 text-muted text-uppercase">Recent</h2>
<div class="adm-card">
    <table class="table adm-table table-sm align-middle">
        <thead><tr><th>Machine</th><th>Member</th><th>Time</th><th>Status</th></tr></thead>
        <tbody>
            @forelse ($recent as $r)
                <tr><td>{{ $r->code }}</td><td>{{ $r->full_name }}</td><td class="small">{{ substr($r->reserved_from, 0, 16) }} → {{ substr($r->reserved_to, 11, 5) }}</td>
                    <td><span class="badge text-bg-{{ $colors[$r->status] }}">{{ $r->status }}</span></td></tr>
            @empty
                <tr><td colspan="4" class="text-muted text-center">Nothing yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
