@extends('layouts.admin')
@section('title', 'System settings')

@section('content')
@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<div class="adm-card">
    <div class="table-responsive">
        <table class="table adm-table align-middle">
            <thead><tr><th>Key</th><th>Description</th><th style="width:16rem">Value</th><th>Last change</th></tr></thead>
            <tbody>
                @foreach ($settings as $s)
                    <tr>
                        <td class="font-monospace small">{{ $s->setting_key }}</td>
                        <td class="small text-muted">{{ $s->description }}</td>
                        <td>
                            @if (in_array($s->setting_key, $editable))
                                <form class="d-flex gap-2" method="post" action="{{ route('admin.settings.update', $s->setting_key) }}">
                                    @csrf
                                    <input class="form-control form-control-sm" name="value" value="{{ $s->setting_value }}" required>
                                    <button class="btn btn-sm btn-outline-light">Save</button>
                                </form>
                            @else
                                <span class="fw-semibold">{{ $s->setting_value }}</span> <span class="badge text-bg-dark border">read-only</span>
                            @endif
                        </td>
                        <td class="small">{{ $s->updated_email ?? '—' }}<div class="text-muted">{{ substr($s->updated_at, 0, 16) }}</div></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
<p class="small text-muted mt-2">Billing block, time zone and currency are read-only: prices and all stored amounts depend on them.</p>
@endsection
