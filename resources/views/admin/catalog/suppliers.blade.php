@extends('layouts.admin')
@section('title', 'Suppliers')

@php $fields = [['name', 'Name'], ['contact_person', 'Contact person'], ['phone', 'Phone'], ['email', 'Email'], ['address', 'Address']]; @endphp

@section('content')
<a class="small text-muted text-decoration-none" href="{{ route('admin.products') }}"><i class="bi bi-arrow-left"></i> Products</a>
@if ($errors->any())<div class="alert alert-danger mt-2">{{ $errors->first() }}</div>@endif

<div class="row g-3 mt-1">
    <div class="col-lg-4">
        <div class="adm-card p-4">
            <h2 class="h6">Add supplier</h2>
            <form method="post" action="{{ route('admin.suppliers.store') }}">
                @csrf
                @foreach ($fields as [$name, $label])
                    <input class="form-control mb-2" name="{{ $name }}" placeholder="{{ $label }}" @if ($name === 'name') required @endif>
                @endforeach
                <input type="hidden" name="status" value="Active">
                <button class="btn btn-success w-100">Add supplier</button>
            </form>
        </div>
    </div>
    <div class="col-lg-8">
        @foreach ($suppliers as $s)
            <div class="adm-card p-3 mb-2">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="fw-semibold">{{ $s->name }}</span>
                        <span class="badge text-bg-{{ $s->status === 'Active' ? 'success' : 'secondary' }}">{{ $s->status }}</span>
                        <div class="small text-muted">{{ $s->contact_person }} · {{ $s->phone }} · {{ $s->email }}</div>
                    </div>
                    <button class="btn btn-sm btn-outline-light" data-bs-toggle="collapse" data-bs-target="#sup{{ $s->id }}">Edit</button>
                </div>
                <form class="collapse mt-2" id="sup{{ $s->id }}" method="post" action="{{ route('admin.suppliers.update', $s->id) }}">
                    @csrf
                    <div class="row g-2">
                        @foreach ($fields as [$name, $label])
                            <div class="col-md-6"><input class="form-control form-control-sm" name="{{ $name }}" value="{{ $s->$name }}" placeholder="{{ $label }}"></div>
                        @endforeach
                        <div class="col-md-6">
                            <select class="form-select form-select-sm" name="status">
                                @foreach (['Active', 'Inactive'] as $st)<option @selected($s->status === $st)>{{ $st }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                    <button class="btn btn-sm btn-success mt-2">Save</button>
                </form>
            </div>
        @endforeach
    </div>
</div>
@endsection
