@extends('layouts.customer')
@section('title', 'Profile')

@section('content')
<h1 class="h3 fw-bold mb-3">My profile</h1>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="cz-card p-4 h-100">
            <h2 class="h5 mb-3">Personal information</h2>
            <dl class="row small mb-3">
                <dt class="col-4 text-muted fw-normal">Member code</dt><dd class="col-8">{{ $customer->customer_code }}</dd>
                <dt class="col-4 text-muted fw-normal">Email (login)</dt><dd class="col-8">{{ $email }}</dd>
                <dt class="col-4 text-muted fw-normal">Tier</dt><dd class="col-8">{{ $customer->tier->name }} · {{ $customer->tier->discount_percent }}% off play time</dd>
            </dl>
            <form method="post" action="{{ route('my.profile.update') }}">
                @csrf
                <div class="mb-3">
                    <label class="form-label" for="full_name">Full name</label>
                    <input class="form-control @error('full_name') is-invalid @enderror" id="full_name" name="full_name" value="{{ old('full_name', $customer->full_name) }}" required maxlength="100">
                    @error('full_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="mb-3">
                    <label class="form-label" for="phone">Phone number</label>
                    <input class="form-control @error('phone') is-invalid @enderror" id="phone" name="phone" value="{{ old('phone', $customer->phone) }}" required>
                    @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <button class="btn btn-cz">Save</button>
            </form>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="cz-card p-4 mb-3">
            <h2 class="h5 mb-1">Wallet PIN</h2>
            <p class="small text-muted">
                @if ($customer->wallet?->pin_hash)
                    Your PIN is set. You need it to pay with your wallet, on the website and at the counter.
                @else
                    <span class="text-warning">You have not set a PIN yet.</span> Set one to pay with your wallet.
                @endif
            </p>
            <form method="post" action="{{ route('my.profile.pin') }}">
                @csrf
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <input class="form-control @error('pin') is-invalid @enderror" name="pin" inputmode="numeric" maxlength="6" placeholder="New PIN (6 digits)" autocomplete="off" required>
                        @error('pin') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-6">
                        <input class="form-control" name="pin_confirmation" inputmode="numeric" maxlength="6" placeholder="Repeat PIN" autocomplete="off" required>
                    </div>
                </div>
                <input class="form-control mb-2 @error('pin_password') is-invalid @enderror" type="password" name="pin_password" placeholder="Your login password" required>
                @error('pin_password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                <button class="btn btn-cz">Save PIN</button>
            </form>
        </div>

        <div class="cz-card p-4">
            <h2 class="h5 mb-3">Change password</h2>
            <form method="post" action="{{ route('my.profile.password') }}">
                @csrf
                <input class="form-control mb-2 @error('current_password') is-invalid @enderror" type="password" name="current_password" placeholder="Current password" required>
                @error('current_password') <div class="invalid-feedback mb-2">{{ $message }}</div> @enderror
                <input class="form-control mb-2 @error('password') is-invalid @enderror" type="password" name="password" placeholder="New password (at least 8 characters)" required>
                @error('password') <div class="invalid-feedback mb-2">{{ $message }}</div> @enderror
                <input class="form-control mb-2" type="password" name="password_confirmation" placeholder="Repeat new password" required>
                <button class="btn btn-cz-outline">Change password</button>
            </form>
        </div>
    </div>
</div>
@endsection
