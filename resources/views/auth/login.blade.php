@extends('layouts.customer')
@section('title', 'Log in')

@section('content')
<div class="row justify-content-center py-lg-4">
    <div class="col-md-6 col-lg-5">
        <div class="cz-card p-4">
            <h1 class="h4 mb-1">Welcome back</h1>
            <p class="text-muted small mb-4">Members and CyberZone staff log in here.</p>
            <form method="post" action="{{ route('login') }}">
                @csrf
                <div class="mb-3">
                    <label class="form-label" for="email">Email</label>
                    <input class="form-control @error('email') is-invalid @enderror" type="email" id="email" name="email" value="{{ old('email') }}" required autofocus>
                    @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="mb-3">
                    <label class="form-label" for="password">Password</label>
                    <input class="form-control" type="password" id="password" name="password" required>
                </div>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="remember" name="remember" value="1">
                    <label class="form-check-label" for="remember">Remember me</label>
                </div>
                <button class="btn btn-cz w-100">Log in</button>
            </form>
            <p class="mt-3 mb-0 small text-muted">New member? <a class="cz-accent" href="{{ route('register') }}">Create an account</a></p>
        </div>
    </div>
</div>
@endsection
