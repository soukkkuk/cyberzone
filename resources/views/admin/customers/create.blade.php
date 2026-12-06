@extends('layouts.admin')
@section('title', 'New member')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-6">
        <a class="small text-muted text-decoration-none" href="{{ route('admin.customers') }}"><i class="bi bi-arrow-left"></i> Customers</a>
        <div class="adm-card p-4 mt-2">
            <h2 class="h5">Register a member at the counter</h2>
            <p class="small text-muted">A temporary password is generated and shown <strong>once</strong>. Give it to the customer; they should change it and set a wallet PIN on the website.</p>
            <form method="post" action="{{ route('admin.customers.store') }}">
                @csrf
                @foreach ([['full_name', 'Full name', 'text'], ['phone', 'Phone number', 'tel'], ['email', 'Email (used to log in)', 'email']] as [$name, $label, $type])
                    <div class="mb-3">
                        <label class="form-label" for="{{ $name }}">{{ $label }}</label>
                        <input class="form-control @error($name) is-invalid @enderror" type="{{ $type }}" id="{{ $name }}" name="{{ $name }}" value="{{ old($name) }}" required>
                        @error($name) <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                @endforeach
                <button class="btn btn-success w-100">Create member</button>
            </form>
        </div>
    </div>
</div>
@endsection
