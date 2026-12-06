@extends('layouts.admin')
@section('title', $e ? 'Edit '.$e->employee_code : 'Add employee')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-8">
        <a class="small text-muted text-decoration-none" href="{{ $e ? route('admin.employees.show', $e->id) : route('admin.employees') }}"><i class="bi bi-arrow-left"></i> Back</a>
        <div class="adm-card p-4 mt-2">
            <form method="post" action="{{ $e ? route('admin.employees.update', $e->id) : route('admin.employees.store') }}">
                @csrf
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label" for="full_name">Full name</label>
                        <input class="form-control @error('full_name') is-invalid @enderror" id="full_name" name="full_name" value="{{ old('full_name', $e->full_name ?? '') }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="gender">Gender</label>
                        <select class="form-select" id="gender" name="gender">@foreach (['Male', 'Female', 'Other'] as $g)<option @selected(old('gender', $e->gender ?? '') === $g)>{{ $g }}</option>@endforeach</select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="birth_date">Birth date</label>
                        <input class="form-control @error('birth_date') is-invalid @enderror" type="date" id="birth_date" name="birth_date" value="{{ old('birth_date', $e->birth_date ?? '') }}" required>
                        @error('birth_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="phone">Phone</label>
                        <input class="form-control @error('phone') is-invalid @enderror" id="phone" name="phone" value="{{ old('phone', $e->phone ?? '') }}" required>
                        @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="email">Email</label>
                        <input class="form-control" type="email" id="email" name="email" value="{{ old('email', $e->email ?? '') }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="address">Address</label>
                        <input class="form-control" id="address" name="address" value="{{ old('address', $e->address ?? '') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="department_id">Department</label>
                        <select class="form-select" id="department_id" name="department_id">@foreach ($departments as $d)<option value="{{ $d->id }}" @selected(old('department_id', $e->department_id ?? '') == $d->id)>{{ $d->name }}</option>@endforeach</select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="position_id">Position</label>
                        <select class="form-select" id="position_id" name="position_id">@foreach ($positions as $p)<option value="{{ $p->id }}" @selected(old('position_id', $e->position_id ?? '') == $p->id)>{{ $p->name }}</option>@endforeach</select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="start_date">Start date</label>
                        <input class="form-control" type="date" id="start_date" name="start_date" value="{{ old('start_date', $e->start_date ?? today()->toDateString()) }}" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="user_id">Login account</label>
                        <select class="form-select @error('user_id') is-invalid @enderror" id="user_id" name="user_id">
                            <option value="">— not linked —</option>
                            @foreach ($users as $u)<option value="{{ $u->id }}" @selected(old('user_id', $e->user_id ?? '') == $u->id)>{{ $u->email }} ({{ $u->role }})</option>@endforeach
                        </select>
                        <div class="form-text">Accounts are created by the Admin; here you only link one.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="status">Status</label>
                        <select class="form-select @error('status') is-invalid @enderror" id="status" name="status">@foreach (['Working', 'OnLeave', 'Resigned'] as $s)<option @selected(old('status', $e->status ?? 'Working') === $s)>{{ $s }}</option>@endforeach</select>
                        @error('status') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
                <button class="btn btn-success w-100 mt-4">{{ $e ? 'Save changes' : 'Create employee' }}</button>
            </form>
        </div>
    </div>
</div>
@endsection
