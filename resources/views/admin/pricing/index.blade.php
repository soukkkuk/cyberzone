@extends('layouts.admin')
@section('title', 'Pricing')

@php use App\Support\PlanType; @endphp

@section('content')
<div class="row g-3">
    @foreach ($current as $zone => $plans)
        <div class="col-md-6">
            <div class="adm-card p-3 h-100">
                <h2 class="h6">{{ $zone }} · in force today</h2>
                @foreach ($plans as $p)
                    <div class="d-flex justify-content-between border-bottom border-secondary-subtle py-2">
                        <span>{{ PlanType::label($p->plan_type) }}
                            @if ($p->plan_type !== 'Hourly')<span class="small text-muted">· {{ $comboMinutes / 60 }}h · start {{ substr($p->window_start, 0, 5) }}–{{ $p->last_start }}</span>@endif
                        </span>
                        <span class="fw-semibold">{{ number_format($p->price) }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
</div>

<div class="row g-3 mt-1">
    <div class="col-lg-4">
        <div class="adm-card p-4">
            <h2 class="h6">Add a new price</h2>
            <p class="small text-muted">Old prices are kept. Running sessions keep the price they started with.</p>
            <form method="post" action="{{ route('admin.pricing.store') }}">
                @csrf
                <select class="form-select mb-2" name="computer_type_id">
                    @foreach ($types as $t)<option value="{{ $t->id }}" @selected(old('computer_type_id') == $t->id)>{{ $t->name }}</option>@endforeach
                </select>
                <select class="form-select mb-2" name="plan_type">
                    @foreach (PlanType::LABELS as $code => $label)<option value="{{ $code }}" @selected(old('plan_type') === $code)>{{ $label }}</option>@endforeach
                </select>
                <input class="form-control mb-2 @error('price') is-invalid @enderror" type="number" name="price" value="{{ old('price') }}" placeholder="Price (VND)" required>
                @error('price') <div class="invalid-feedback mb-2">{{ $message }}</div> @enderror
                <label class="form-label small" for="effective_from">Effective from</label>
                <input class="form-control mb-2 @error('effective_from') is-invalid @enderror" type="date" id="effective_from" name="effective_from" value="{{ old('effective_from', now()->addDay()->toDateString()) }}" min="{{ now()->toDateString() }}" required>
                @error('effective_from') <div class="invalid-feedback mb-2">{{ $message }}</div> @enderror
                <button class="btn btn-success w-100" onclick="return confirm('Save this new price?');">Save price</button>
            </form>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="adm-card">
            <div class="p-3 pb-0"><h2 class="h6">Price history</h2></div>
            <div class="table-responsive">
                <table class="table adm-table table-sm align-middle">
                    <thead><tr><th>Effective from</th><th>Zone</th><th>Package</th><th>Window</th><th class="text-end">Price</th></tr></thead>
                    <tbody>
                        @foreach ($history as $h)
                            <tr>
                                <td>{{ $h->effective_from }}</td><td>{{ $h->type_name }}</td><td>{{ PlanType::short($h->plan_type) }}</td>
                                <td class="small">{{ $h->window_start ? substr($h->window_start, 0, 5).'–'.substr($h->window_end, 0, 5) : '—' }}</td>
                                <td class="text-end">{{ number_format($h->price) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
