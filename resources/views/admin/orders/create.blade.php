@extends('layouts.admin')
@section('title', 'New order')

@section('content')
<a class="small text-muted text-decoration-none" href="{{ route('admin.orders') }}"><i class="bi bi-arrow-left"></i> Orders</a>

<form method="post" action="{{ route('admin.orders.store') }}" id="orderForm" class="mt-2">
    @csrf
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="row g-3">
        <div class="col-lg-8">
            @foreach ($menu as $category => $products)
                <h2 class="h6 text-muted text-uppercase mt-2">{{ $category }}</h2>
                <div class="row g-2">
                    @foreach ($products as $p)
                        <div class="col-sm-6 col-xl-4">
                            <div class="adm-card p-2 px-3 d-flex align-items-center gap-2 @if ($p->stock_qty < 1) opacity-50 @endif">
                                <div class="flex-grow-1">
                                    <div class="small fw-semibold">{{ $p->name }}</div>
                                    <div class="small text-muted">{{ number_format($p->sale_price) }} · stock {{ $p->stock_qty }}</div>
                                </div>
                                <input class="form-control form-control-sm text-center" style="width:4rem" type="number" name="qty[{{ $p->id }}]"
                                       min="0" max="{{ min($maxQty, $p->stock_qty) }}" value="{{ old('qty.'.$p->id, 0) }}" data-price="{{ $p->sale_price }}" @disabled($p->stock_qty < 1)>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>

        <div class="col-lg-4">
            <div class="adm-card p-3 sticky-top" style="top:4rem">
                <label class="form-label fw-semibold" for="target">Deliver to</label>
                <select class="form-select mb-3" id="target" name="target">
                    @foreach ($sessions as $s)
                        <option value="{{ $s->id }}" @selected(old('target') == $s->id)>{{ $s->code }} · {{ $s->full_name ?? $s->guest_name }}</option>
                    @endforeach
                    <option value="takeaway" @selected(old('target', $sessions->isEmpty() ? 'takeaway' : null) === 'takeaway')>Take-away (pay now)</option>
                </select>

                <div id="sessionBox">
                    <input class="form-control mb-3" name="note" maxlength="255" placeholder="Note (optional)" value="{{ old('note') }}">
                    <p class="small text-muted">Added to the session invoice when the session ends.</p>
                </div>

                <div id="takeawayBox">
                    <input class="form-control mb-2" name="member" value="{{ old('member') }}" placeholder="Member phone / code (optional)">
                    <div class="d-flex gap-3 mb-2">
                        @can('payment.cash')<label><input class="form-check-input" type="radio" name="method" value="Cash" @checked(old('method', 'Cash') === 'Cash')> Cash</label>@endcan
                        @can('payment.wallet')<label><input class="form-check-input" type="radio" name="method" value="Wallet" @checked(old('method') === 'Wallet')> Wallet</label>@endcan
                    </div>
                    <input class="form-control mb-2" name="pin" inputmode="numeric" maxlength="6" placeholder="Wallet PIN (only for wallet)" autocomplete="off">
                </div>

                <div class="fs-5 my-2">Total: <strong id="orderTotal">0</strong> VND</div>
                <button class="btn btn-success w-100" onclick="this.disabled=true; this.form.submit();">Save</button>
            </div>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script>
    (function () {
        const form = document.getElementById('orderForm');
        const target = document.getElementById('target');
        function sync() {
            const take = target.value === 'takeaway';
            document.getElementById('takeawayBox').hidden = !take;
            document.getElementById('sessionBox').hidden = take;
        }
        function total() {
            let t = 0;
            form.querySelectorAll('[data-price]').forEach(function (i) { t += (parseInt(i.value) || 0) * parseInt(i.dataset.price); });
            document.getElementById('orderTotal').textContent = t.toLocaleString('en-US');
        }
        target.addEventListener('change', sync);
        form.addEventListener('input', total);
        sync(); total();
    })();
</script>
@endpush
