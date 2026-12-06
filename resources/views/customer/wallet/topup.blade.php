@extends('layouts.customer')
@section('title', 'Top up')

@section('content')
<div class="row justify-content-center">
    <div class="col-md-8 col-lg-6">
        <a class="small text-muted text-decoration-none" href="{{ route('my.wallet') }}"><i class="bi bi-arrow-left"></i> Back to wallet</a>
        <div class="cz-card p-4 mt-2">
            <h1 class="h4 mb-1">Top up your wallet</h1>
            <p class="small text-muted mb-4">Online payment is simulated for this project. No real money is charged.</p>

            <form method="post" action="{{ route('my.wallet.topup.store') }}">
                @csrf
                <label class="form-label fw-semibold">Choose an amount</label>
                <div class="row g-2 mb-3">
                    @foreach ($quickAmounts as $quick)
                        <div class="col-4">
                            <button type="button" class="btn btn-cz-outline w-100 py-3 fw-semibold" data-amount="{{ $quick }}">{{ number_format($quick / 1000) }}K</button>
                        </div>
                    @endforeach
                </div>

                <label class="form-label" for="amount">Or enter an amount (VND)</label>
                <input class="form-control form-control-lg @error('amount') is-invalid @enderror" type="number" id="amount" name="amount"
                       min="{{ $min }}" max="{{ $max }}" step="{{ $step }}" value="{{ old('amount') }}" required>
                @error('amount') <div class="invalid-feedback">{{ $message }}</div> @enderror
                <div class="form-text">From {{ number_format($min) }} to {{ number_format($max) }} VND, in steps of {{ number_format($step) }}.</div>

                <button class="btn btn-cz btn-lg w-100 mt-4">Continue to payment</button>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    // Nút số tiền nhanh: điền sẵn vào ô nhập
    document.querySelectorAll('[data-amount]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('amount').value = btn.dataset.amount;
        });
    });
</script>
@endpush
