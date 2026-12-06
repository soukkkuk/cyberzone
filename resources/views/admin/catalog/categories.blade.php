@extends('layouts.admin')
@section('title', 'Categories')

@section('content')
<a class="small text-muted text-decoration-none" href="{{ route('admin.products') }}"><i class="bi bi-arrow-left"></i> Products</a>
<div class="row g-3 mt-1">
    <div class="col-lg-4">
        <div class="adm-card p-4">
            <h2 class="h6">Add category</h2>
            <form method="post" action="{{ route('admin.categories.store') }}" class="d-flex gap-2">
                @csrf
                <input class="form-control @error('name') is-invalid @enderror" name="name" placeholder="Name" required maxlength="80">
                <button class="btn btn-success">Add</button>
            </form>
            @error('name') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
        </div>
    </div>
    <div class="col-lg-8">
        <div class="adm-card p-3">
            @foreach ($categories as $c)
                <form method="post" action="{{ route('admin.categories.update', $c->id) }}" class="d-flex gap-2 align-items-center border-bottom border-secondary-subtle py-2">
                    @csrf
                    <input class="form-control form-control-sm" name="name" value="{{ $c->name }}" required maxlength="80">
                    <span class="small text-muted text-nowrap">{{ $c->products }} products</span>
                    <button class="btn btn-sm btn-outline-light">Rename</button>
                </form>
            @endforeach
        </div>
    </div>
</div>
@endsection
