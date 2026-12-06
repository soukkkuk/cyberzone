@extends('layouts.customer')
@section('title', 'Food & drinks')

@php
    $icons = ['Drinks' => 'bi-cup-straw', 'Instant Noodles' => 'bi-egg-fried', 'Snacks' => 'bi-basket'];
    $colors = ['Pending' => 'warning', 'Confirmed' => 'info', 'Completed' => 'success', 'Cancelled' => 'secondary'];
    $labels = ['Pending' => 'Waiting', 'Confirmed' => 'Preparing', 'Completed' => 'Delivered', 'Cancelled' => 'Cancelled'];
@endphp

@section('content')
<h1 class="h3 fw-bold mb-1">Food &amp; drinks</h1>

@if (! $session)
    <div class="cz-card p-4 mt-3">
        <div class="h5 mb-1">You are not playing right now</div>
        <p class="text-muted mb-0">Orders are delivered to your machine, so you can order only during a session. Ask the counter to start your session first.</p>
    </div>
@else
    <p class="text-muted">Delivered to <strong class="cz-accent">{{ $session->computer_code }}</strong>. Added to your session invoice, pay when you finish.</p>

    @if ($myOrders->isNotEmpty())
        <h2 class="h5 cz-section-title mt-4 mb-2">My orders this session</h2>
        <div class="row g-2 mb-4" id="myOrders" data-signature="{{ $myOrders->map(fn ($o) => $o->id.$o->status)->implode('|') }}">
            @foreach ($myOrders as $o)
                <div class="col-md-6 col-lg-4">
                    <div class="cz-card p-3 h-100">
                        <div class="d-flex justify-content-between">
                            <span class="fw-semibold">{{ $o->order_code }}</span>
                            <span class="badge text-bg-{{ $colors[$o->status] }}">{{ $labels[$o->status] }}</span>
                        </div>
                        <div class="small text-muted mt-1">{{ $o->lines->map(fn ($l) => $l->quantity.' × '.$l->name)->implode(', ') }}</div>
                        <div class="d-flex justify-content-between align-items-center mt-2">
                            <span class="fw-semibold">{{ number_format($o->total_amount) }} VND</span>
                            @if ($o->status === 'Pending')
                                <form method="post" action="{{ route('my.orders.cancel', $o->id) }}" onsubmit="return confirm('Cancel this order?');">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-danger">Cancel</button>
                                </form>
                            @endif
                        </div>
                        @if ($o->cancel_reason)<div class="small text-muted mt-1">{{ $o->cancel_reason }}</div>@endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @error('items') <div class="alert alert-danger">{{ $message }}</div> @enderror

    <form method="post" action="{{ route('my.orders.store') }}" id="orderForm">
        @csrf
        @foreach ($menu as $category => $products)
            <h2 class="h5 cz-section-title mt-3 mb-2"><i class="bi {{ $icons[$category] ?? 'bi-bag' }} cz-accent"></i> {{ $category }}</h2>
            <div class="row g-2">
                @foreach ($products as $p)
                    <div class="col-sm-6 col-lg-4">
                        <div class="cz-card p-3 h-100 d-flex align-items-center gap-3 @if ($p->stock_qty < 1) opacity-50 @endif">
                            <div class="flex-grow-1">
                                <div class="fw-semibold">{{ $p->name }}</div>
                                <div class="small cz-accent">{{ number_format($p->sale_price) }} VND</div>
                                @if ($p->stock_qty < 1)<div class="small text-danger">Sold out</div>@endif
                            </div>
                            <input class="form-control text-center" style="width:4.5rem" type="number" name="qty[{{ $p->id }}]" min="0"
                                   max="{{ min($maxQty, $p->stock_qty) }}" value="{{ old('qty.'.$p->id, 0) }}" data-price="{{ $p->sale_price }}" @disabled($p->stock_qty < 1)>
                        </div>
                    </div>
                @endforeach
            </div>
        @endforeach

        <div class="cz-card p-3 mt-4 d-flex flex-wrap align-items-center gap-3 sticky-bottom">
            <input class="form-control flex-grow-1" style="max-width:24rem" name="note" maxlength="255" placeholder="Note for the staff (optional)" value="{{ old('note') }}">
            <div class="ms-auto fs-5">Total: <strong class="cz-accent" id="orderTotal">0</strong> VND</div>
            <button class="btn btn-cz btn-lg">Place order</button>
        </div>
    </form>
@endif
@endsection

@push('scripts')
<script>
    // Tính tổng tạm ở trình duyệt (Backend vẫn tự tính lại khi lưu)
    (function () {
        const form = document.getElementById('orderForm');
        if (form) {
            const update = function () {
                let total = 0;
                form.querySelectorAll('[data-price]').forEach(function (i) { total += (parseInt(i.value) || 0) * parseInt(i.dataset.price); });
                document.getElementById('orderTotal').textContent = total.toLocaleString('en-US');
            };
            form.addEventListener('input', update);
            update();
        }
        // Đơn đang chờ: tải lại mỗi 15 giây để thấy trạng thái mới (trừ khi đang chọn món)
        const mine = document.getElementById('myOrders');
        if (mine && /Pending|Confirmed/.test(mine.dataset.signature)) {
            setInterval(function () {
                const typing = form && Array.from(form.querySelectorAll('[data-price]')).some(function (i) { return (parseInt(i.value) || 0) > 0; });
                if (!typing) location.reload();
            }, 15000);
        }
    })();
</script>
@endpush
