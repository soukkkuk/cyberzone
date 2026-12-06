@extends('layouts.admin')
@section('title', 'Food orders')

@php $colors = ['Pending' => 'warning', 'Confirmed' => 'info', 'Completed' => 'success', 'Cancelled' => 'secondary']; @endphp

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <ul class="nav nav-pills">
        @foreach (['Active' => 'To do', 'Completed' => 'Delivered', 'Cancelled' => 'Cancelled'] as $t => $label)
            <li class="nav-item">
                <a class="nav-link @if ($tab === $t) active @endif" href="{{ route('admin.orders', ['tab' => $t]) }}">
                    {{ $label }} @if ($t === 'Active')<span class="badge text-bg-warning">{{ $activeCount }}</span>@endif
                </a>
            </li>
        @endforeach
    </ul>
    @can('order.create')
        <a class="btn btn-success" href="{{ route('admin.orders.create') }}"><i class="bi bi-plus-lg"></i> New order / take-away</a>
    @endcan
</div>

@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

<div class="row g-3">
    @forelse ($orders as $o)
        <div class="col-md-6 col-xl-4">
            <div class="adm-card p-3 h-100 d-flex flex-column">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="h5 mb-0">{{ $o->computer_code ?? 'Take-away' }}</div>
                        <div class="small text-muted">{{ $o->order_code }} · {{ $o->channel }} · {{ substr($o->created_at, 11, 5) }}</div>
                    </div>
                    <span class="badge text-bg-{{ $colors[$o->status] }}">{{ $o->status }}</span>
                </div>
                <div class="small mt-1">{{ $o->full_name ?? $o->guest_name ?? 'Guest' }}</div>
                <ul class="list-unstyled small my-2 flex-grow-1">
                    @foreach ($o->lines as $l)
                        <li class="d-flex justify-content-between">
                            <span>{{ $l->quantity }} × {{ $l->name }}
                                @if (in_array($o->status, ['Pending', 'Confirmed']) && $l->stock_qty < $l->quantity)<span class="text-danger">(stock {{ $l->stock_qty }})</span>@endif
                            </span>
                            <span>{{ number_format($l->line_total) }}</span>
                        </li>
                    @endforeach
                </ul>
                @if ($o->note)<div class="small text-warning mb-2"><i class="bi bi-chat-left-text"></i> {{ $o->note }}</div>@endif
                @if ($o->cancel_reason)<div class="small text-muted mb-2">Reason: {{ $o->cancel_reason }}</div>@endif
                <div class="d-flex justify-content-between align-items-center border-top border-secondary-subtle pt-2">
                    <strong>{{ number_format($o->total_amount) }} VND</strong>
                    @if (in_array($o->status, ['Pending', 'Confirmed']))
                        @can('order.manage')
                            <div class="d-flex gap-1">
                                @if ($o->status === 'Pending')
                                    <form method="post" action="{{ route('admin.orders.confirm', $o->id) }}">@csrf<button class="btn btn-sm btn-outline-info">Confirm</button></form>
                                @endif
                                <form method="post" action="{{ route('admin.orders.complete', $o->id) }}">@csrf<button class="btn btn-sm btn-success">Delivered</button></form>
                                <button class="btn btn-sm btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#cancel{{ $o->id }}">Cancel</button>
                            </div>
                        @endcan
                    @endif
                </div>
                <form class="collapse mt-2" id="cancel{{ $o->id }}" method="post" action="{{ route('admin.orders.cancel', $o->id) }}">
                    @csrf
                    <div class="input-group input-group-sm">
                        <input class="form-control" name="reason" placeholder="Reason" required maxlength="255">
                        <button class="btn btn-danger">Confirm cancel</button>
                    </div>
                </form>
            </div>
        </div>
    @empty
        <div class="col-12"><div class="adm-card p-4 text-center text-muted">No orders here.</div></div>
    @endforelse
</div>
@endsection

@push('scripts')
@if ($tab === 'Active')
<script>
    setInterval(function () { if (!document.querySelector('.collapse.show')) location.reload(); }, 15000);
</script>
@endif
@endpush
