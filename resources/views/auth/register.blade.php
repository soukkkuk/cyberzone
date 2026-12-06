@extends('layouts.customer')
@section('title', 'Register')

@section('content')
<div class="row justify-content-center py-lg-4">
    <div class="col-md-7 col-lg-6">
        <div class="cz-card p-4">
            <h1 class="h4 mb-1">Create your member account</h1>
            <p class="text-muted small mb-4">New members start at the Bronze tier with an empty wallet.</p>
            <form method="post" action="{{ route('register') }}">
                @csrf
                @foreach ([
                    ['full_name', 'Full name', 'text'],
                    ['phone', 'Phone number', 'tel'],
                    ['email', 'Email', 'email'],
                    ['password', 'Password (at least 8 characters)', 'password'],
                    ['password_confirmation', 'Confirm password', 'password'],
                ] as [$name, $label, $type])
                    <div class="mb-3">
                        <label class="form-label" for="{{ $name }}">{{ $label }}</label>
                        <input class="form-control @error($name) is-invalid @enderror" type="{{ $type }}" id="{{ $name }}" name="{{ $name }}"
                               value="{{ $type === 'password' ? '' : old($name) }}" required>
                        @error($name) <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                @endforeach
                <button class="btn btn-cz w-100">Register</button>
            </form>
            <p class="mt-3 mb-0 small text-muted">Already a member? <a class="cz-accent" href="{{ route('login') }}">Log in</a></p>
        </div>
    </div>
</div>
@endsection
