@extends('layouts.admin')
@section('title', 'Invoices')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <ul class="nav nav-pills">
        @foreach (['Unpaid' => 'warning', 'Open' => 'info', 'Paid' => 'success', 'Cancelled' => 'secondary'] as $s => $c)
            <li class="nav-item">
                <a class="nav-link @if ($status === $s) active @endif" href="{{ route('admin.invoices', ['status' => $s]) }}">
                    {{ $s }} <span class="badge text-bg-{{ $c }}">{{ $counts[$s] ?? 0 }}</span>
                </a>
            </li>
        @endforeach
    </ul>
    <form class="d-flex gap-2" method="get">
        <input type="hidden" name="status" value="{{ $status }}">
        <input class="form-control form-control-sm" name="q" value="{{ request('q') }}" placeholder="Code, name, phone, PC">
        <button class="btn btn-sm btn-outline-secondary">Search</button>
    </form>
</div>

@if ($status === 'Open')
    <p class="small text-muted">Open = the session is still running. It is billed when the session ends.</p>
@endif

<div class="adm-card">
    <div class="table-responsive">
        <table class="table table-hover adm-table align-middle">
            <thead><tr><th>Invoice</th><th>Session</th><th>Machine</th><th>Customer</th><th class="text-end">Total</th><th class="text-end">Paid</th><th class="text-end">Remaining</th><th></th></tr></thead>
            <tbody>
                @forelse ($invoices as $i)
                    <tr>
                        <td class="fw-semibold">{{ $i->invoice_code }}<div class="small text-muted">{{ substr($i->created_at, 0, 16) }}</div></td>
                        <td>{{ $i->session_code ?? '—' }}</td>
                        <td>{{ $i->computer_code ?? '—' }}</td>
                        <td>{{ $i->full_name ?? ($i->guest_name ? $i->guest_name.' (guest)' : '—') }}</td>
                        <td class="text-end">{{ number_format($i->total_amount) }}</td>
                        <td class="text-end">{{ number_format($i->paid_amount) }}</td>
                        <td class="text-end fw-semibold {{ $i->total_amount > $i->paid_amount ? 'text-warning' : '' }}">{{ number_format($i->total_amount - $i->paid_amount) }}</td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-light" href="{{ route('admin.invoices.show', $i->id) }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">No {{ strtolower($status) }} invoices.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $invoices->links('pagination::bootstrap-5') }}</div>
@endsection
