<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Code;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bảo trì máy: mở phiếu (máy -> Maintenance), hoàn tất (máy -> Available).
 * Database chặn: mỗi máy chỉ 1 phiếu Open; máy InUse / Reserved không chuyển sang Maintenance được (trigger).
 * Đang bảo trì thì không mở phiên được (BR02, trigger).
 */
class MaintenanceController extends Controller
{
    public function index()
    {
        $logs = DB::table('maintenance_logs as m')
            ->join('computers as c', 'c.id', '=', 'm.computer_id')
            ->join('users as r', 'r.id', '=', 'm.reported_by')
            ->leftJoin('users as d', 'd.id', '=', 'm.resolved_by')
            ->orderByRaw("m.status = 'Open' DESC")->orderByDesc('m.id')
            ->limit(50)
            ->get(['m.*', 'c.code', 'r.email as reported_email', 'd.email as resolved_email']);

        return view('admin.maintenance.index', [
            'open' => $logs->where('status', 'Open'),
            'done' => $logs->where('status', 'Done'),
            'available' => DB::table('computers')->where('is_active', 1)->where('status', 'Available')->orderBy('code')->pluck('code', 'id'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'computer_id' => ['required', 'integer', 'exists:computers,id'],
            'issue' => ['required', 'string', 'max:255'],
        ]);

        try {
            DB::transaction(function () use ($data, $request) {
                $status = DB::table('computers')->where('id', $data['computer_id'])->lockForUpdate()->value('status');
                if ($status !== 'Available') {
                    throw ValidationException::withMessages(['computer_id' => 'Only an Available machine can go to maintenance (now: '.$status.').']);
                }
                DB::table('computers')->where('id', $data['computer_id'])->update(['status' => 'Maintenance', 'updated_at' => now()]);
                $id = DB::table('maintenance_logs')->insertGetId([
                    'computer_id' => $data['computer_id'],
                    'reported_by' => $request->user()->id,
                    'issue' => $data['issue'],
                    'started_at' => now(),
                    'status' => 'Open',
                ]);
                Audit::log('maintenance.open', 'maintenance_log', $id, $data['issue']);
            });
        } catch (QueryException $e) {
            throw ValidationException::withMessages(['computer_id' => Code::dbMessage($e) ?? 'This machine already has an open maintenance record.']);
        }

        return back()->with('success', 'Maintenance started. The machine is hidden from new sessions.');
    }

    public function finish(Request $request, int $id)
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:255']]);

        $ok = DB::transaction(function () use ($id, $data, $request) {
            $log = DB::table('maintenance_logs')->where('id', $id)->where('status', 'Open')->lockForUpdate()->first();
            if (! $log) {
                return false;
            }
            DB::table('maintenance_logs')->where('id', $id)->update([
                'status' => 'Done', 'finished_at' => now(), 'resolved_by' => $request->user()->id, 'note' => $data['note'] ?? null,
            ]);
            DB::table('computers')->where('id', $log->computer_id)->where('status', 'Maintenance')
                ->update(['status' => 'Available', 'last_maintenance_date' => today(), 'updated_at' => now()]);
            Audit::log('maintenance.done', 'maintenance_log', $id, $data['note'] ?? null);

            return true;
        });

        return back()->with($ok ? 'success' : 'error', $ok ? 'Maintenance finished. The machine is available again.' : 'This record is already closed.');
    }
}
