@extends('layouts.admin')
@section('title', 'Promotions & campaigns')

@php
    $fmt = fn ($p) => $p->discount_type === 'Percent' ? $p->discount_value.'%' : number_format($p->discount_value).' VND';
    $today = today()->toDateString();
@endphp

@section('content')
@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

<div class="row g-3">
    <div class="col-xl-8">
        <div class="adm-card">
            <div class="p-3 pb-0"><h2 class="h6">Campaign results</h2>
                <p class="small text-muted mb-2">Codes are entered by staff at the counter or by members on the website. One code per invoice.</p></div>
            <div class="table-responsive">
                <table class="table adm-table align-middle">
                    <thead><tr><th>Code</th><th>Discount</th><th>Period</th><th class="text-end">Invoices</th><th class="text-end">Discount given</th><th class="text-end">Paid revenue</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($promotions as $p)
                            @php $running = $p->is_active && $today >= $p->start_date && $today <= $p->end_date; @endphp
                            <tr>
                                <td><span class="fw-semibold font-monospace">{{ $p->code }}</span><div class="small text-muted">{{ $p->name }}</div></td>
                                <td>{{ $fmt($p) }} on {{ $p->applies_to }}@if ($p->min_amount)<div class="small text-muted">min {{ number_format($p->min_amount) }}</div>@endif</td>
                                <td class="small">{{ $p->start_date }} → {{ $p->end_date }}</td>
                                <td class="text-end">{{ $p->used }}</td>
                                <td class="text-end text-warning">{{ number_format($p->discount_given) }}</td>
                                <td class="text-end">{{ number_format($p->revenue) }}</td>
                                <td><span class="badge text-bg-{{ $running ? 'success' : ($p->is_active ? 'info' : 'secondary') }}">{{ $running ? 'Running' : ($p->is_active ? ($today < $p->start_date ? 'Scheduled' : 'Ended') : 'Off') }}</span></td>
                                <td class="text-end"><button class="btn btn-sm btn-outline-light" data-bs-toggle="collapse" data-bs-target="#promo{{ $p->id }}">Edit</button></td>
                            </tr>
                            <tr class="collapse" id="promo{{ $p->id }}">
                                <td colspan="8">
                                    <form class="row g-2" method="post" action="{{ route('admin.promotions.update', $p->id) }}">
                                        @csrf
                                        @include('admin.promotions.fields', ['p' => $p, 'locked' => $p->used > 0])
                                        <div class="col-12"><button class="btn btn-sm btn-success">Save</button>
                                            @if ($p->used)<span class="small text-muted ms-2">Already used: only name, end date and on/off can change.</span>@endif</div>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <form class="adm-card p-4 row g-2 mx-0" method="post" action="{{ route('admin.promotions.store') }}">
            @csrf
            <h2 class="h6 px-0">New campaign / code</h2>
            @include('admin.promotions.fields', ['p' => null, 'locked' => false])
            <div class="col-12 px-0"><button class="btn btn-success w-100">Create</button></div>
        </form>
    </div>
</div>
@endsection
