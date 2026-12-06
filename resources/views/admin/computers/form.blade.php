@extends('layouts.admin')
@section('title', $pc ? 'Edit '.$pc->code : 'Add machine')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-7">
        <a class="small text-muted text-decoration-none" href="{{ route('admin.computers') }}"><i class="bi bi-arrow-left"></i> Computers</a>
        <div class="adm-card p-4 mt-2">
            <form method="post" action="{{ $pc ? route('admin.computers.update', $pc->id) : route('admin.computers.store') }}">
                @csrf
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="code">Code</label>
                        <input class="form-control @error('code') is-invalid @enderror" id="code" name="code" value="{{ old('code', $pc->code ?? '') }}" placeholder="PC26" required>
                        @error('code') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="computer_type_id">Zone</label>
                        <select class="form-select @error('computer_type_id') is-invalid @enderror" id="computer_type_id" name="computer_type_id">
                            @foreach ($types as $t)
                                <option value="{{ $t->id }}" @selected(old('computer_type_id', $pc->computer_type_id ?? null) == $t->id) data-desc="{{ $t->description }}">{{ $t->name }}</option>
                            @endforeach
                        </select>
                        @error('computer_type_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    @foreach ([['cpu', 'CPU', 'text', 6], ['ram_gb', 'RAM (GB)', 'number', 6], ['vga', 'Graphics card', 'text', 6], ['monitor', 'Monitor', 'text', 6]] as [$name, $label, $type, $col])
                        <div class="col-md-{{ $col }}">
                            <label class="form-label" for="{{ $name }}">{{ $label }}</label>
                            <input class="form-control @error($name) is-invalid @enderror" type="{{ $type }}" id="{{ $name }}" name="{{ $name }}" value="{{ old($name, $pc->$name ?? '') }}" required>
                            @error($name) <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    @endforeach
                </div>
                <button class="btn btn-success mt-4 w-100">{{ $pc ? 'Save changes' : 'Add machine' }}</button>
            </form>
        </div>
    </div>
</div>
@endsection
