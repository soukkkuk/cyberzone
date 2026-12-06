@extends('layouts.admin')
@section('title', 'Computers')

@php use App\Support\MachineStatus; @endphp

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="small text-muted">
        {{ $computers->where('is_active', 1)->count() }} machines in service
        @if ($inactiveCount)
            · <a href="{{ route('admin.computers', ['inactive' => $showInactive ? 0 : 1]) }}">{{ $showInactive ? 'Hide' : 'Show' }} {{ $inactiveCount }} retired</a>
        @endif
    </div>
    <div class="d-flex gap-2">
        @can('maintenance.manage')
            <a class="btn btn-outline-secondary" href="{{ route('admin.maintenance') }}"><i class="bi bi-tools"></i> Maintenance</a>
        @endcan
        @can('computer.manage')
            <a class="btn btn-success" href="{{ route('admin.computers.create') }}"><i class="bi bi-plus-lg"></i> Add machine</a>
        @endcan
    </div>
</div>

<div class="adm-card">
    <div class="table-responsive">
        <table class="table table-hover adm-table align-middle">
            <thead><tr><th>Code</th><th>Zone</th><th>CPU</th><th>RAM</th><th>VGA</th><th>Monitor</th><th>Last maintenance</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @foreach ($computers as $pc)
                    <tr class="{{ $pc->is_active ? '' : 'opacity-50' }}">
                        <td class="fw-semibold">{{ $pc->code }}</td>
                        <td>{{ $pc->zone }}</td>
                        <td class="small">{{ $pc->cpu }}</td>
                        <td>{{ $pc->ram_gb }} GB</td>
                        <td class="small">{{ $pc->vga }}</td>
                        <td class="small">{{ $pc->monitor }}</td>
                        <td class="small">{{ $pc->last_maintenance_date ?? '—' }}</td>
                        <td>
                            @if ($pc->is_active)
                                <span class="badge text-bg-{{ MachineStatus::color($pc->status) }}">{{ MachineStatus::label($pc->status) }}</span>
                            @else
                                <span class="badge text-bg-dark border">Retired</span>
                            @endif
                        </td>
                        <td class="text-end text-nowrap">
                            @can('computer.manage')
                                <a class="btn btn-sm btn-outline-light" href="{{ route('admin.computers.edit', $pc->id) }}">Edit</a>
                                <form class="d-inline" method="post" action="{{ route('admin.computers.toggle', $pc->id) }}"
                                      onsubmit="return confirm('{{ $pc->is_active ? 'Retire' : 'Reactivate' }} {{ $pc->code }}?');">
                                    @csrf
                                    <button class="btn btn-sm {{ $pc->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}">{{ $pc->is_active ? 'Retire' : 'Reactivate' }}</button>
                                </form>
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
