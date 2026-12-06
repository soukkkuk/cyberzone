@extends('layouts.admin')
@section('title', 'Maintenance')

@section('content')
<div class="row g-3">
    <div class="col-lg-4">
        <div class="adm-card p-4">
            <h2 class="h6">Send a machine to maintenance</h2>
            <p class="small text-muted">Only Available machines. Machines in use or held for a request must be freed first.</p>
            <form method="post" action="{{ route('admin.maintenance.store') }}">
                @csrf
                <select class="form-select mb-2 @error('computer_id') is-invalid @enderror" name="computer_id" required>
                    @foreach ($available as $id => $code)<option value="{{ $id }}">{{ $code }}</option>@endforeach
                </select>
                @error('computer_id') <div class="invalid-feedback mb-2">{{ $message }}</div> @enderror
                <input class="form-control mb-2 @error('issue') is-invalid @enderror" name="issue" maxlength="255" placeholder="Issue, e.g. mouse not working" required>
                <button class="btn btn-warning w-100"><i class="bi bi-tools"></i> Start maintenance</button>
            </form>
        </div>
    </div>

    <div class="col-lg-8">
        <h2 class="h6 text-muted text-uppercase">Open ({{ $open->count() }})</h2>
        @forelse ($open as $m)
            <div class="adm-card p-3 mb-2">
                <div class="d-flex justify-content-between">
                    <div>
                        <span class="fw-bold">{{ $m->code }}</span> · {{ $m->issue }}
                        <div class="small text-muted">since {{ substr($m->started_at, 0, 16) }} · {{ $m->reported_email }}</div>
                    </div>
                    <span class="badge text-bg-secondary align-self-start">Open</span>
                </div>
                <form class="d-flex gap-2 mt-2" method="post" action="{{ route('admin.maintenance.finish', $m->id) }}">
                    @csrf
                    <input class="form-control form-control-sm" name="note" maxlength="255" placeholder="What was done (optional)">
                    <button class="btn btn-sm btn-success text-nowrap">Mark fixed</button>
                </form>
            </div>
        @empty
            <div class="adm-card p-3 mb-2 text-muted small">No machine is under maintenance.</div>
        @endforelse

        <h2 class="h6 text-muted text-uppercase mt-4">History</h2>
        <div class="adm-card">
            <div class="table-responsive">
                <table class="table adm-table table-sm align-middle">
                    <thead><tr><th>Machine</th><th>Issue</th><th>From</th><th>To</th><th>Fixed by</th><th>Note</th></tr></thead>
                    <tbody>
                        @forelse ($done as $m)
                            <tr>
                                <td>{{ $m->code }}</td><td class="small">{{ $m->issue }}</td>
                                <td class="small">{{ substr($m->started_at, 0, 16) }}</td><td class="small">{{ substr($m->finished_at, 0, 16) }}</td>
                                <td class="small">{{ $m->resolved_email }}</td><td class="small text-muted">{{ $m->note }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted">No history yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
