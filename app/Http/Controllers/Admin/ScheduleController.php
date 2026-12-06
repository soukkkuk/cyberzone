<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Phân ca theo tuần (schedule.manage) và lương giờ của ca (shift.manage). */
class ScheduleController extends Controller
{
    public function index(Request $request)
    {
        $monday = ($request->filled('week') ? Carbon::parse($request->query('week')) : today())->startOfWeek();
        $days = collect(range(0, 6))->map(fn ($i) => $monday->copy()->addDays($i));

        return view('admin.schedules.index', [
            'monday' => $monday,
            'days' => $days,
            'employees' => DB::table('employees')->where('status', 'Working')->orderBy('employee_code')->get(['id', 'employee_code', 'full_name']),
            'shifts' => DB::table('shifts')->where('is_active', 1)->orderBy('start_time')->get(),
            'allShifts' => DB::table('shifts')->orderBy('id')->get(),
            'cells' => DB::table('work_schedules as w')->join('shifts as s', 's.id', '=', 'w.shift_id')
                ->where('w.status', 'Scheduled')
                ->whereBetween('w.work_date', [$monday->toDateString(), $monday->copy()->addDays(6)->toDateString()])
                ->get(['w.id', 'w.employee_id', 'w.work_date', 's.code', 's.name',
                    DB::raw('EXISTS(SELECT 1 FROM attendance a WHERE a.schedule_id = w.id) AS attended')])
                ->groupBy(fn ($c) => $c->employee_id.'|'.$c->work_date),
        ]);
    }

    public function assign(Request $request)
    {
        $d = $request->validate([
            'employee_id' => ['required', 'exists:employees,id'],
            'shift_id' => ['required', 'exists:shifts,id'],
            'work_date' => ['required', 'date', 'after_or_equal:today'],
        ], ['work_date.after_or_equal' => 'Shifts can only be planned from today on.']);

        $existing = DB::table('work_schedules')->where('employee_id', $d['employee_id'])->where('work_date', $d['work_date'])->where('shift_id', $d['shift_id'])->first();
        if ($existing && $existing->status === 'Scheduled') {
            throw ValidationException::withMessages(['shift_id' => 'Already scheduled.']);
        }
        $existing
            ? DB::table('work_schedules')->where('id', $existing->id)->update(['status' => 'Scheduled', 'assigned_by' => $request->user()->id])
            : DB::table('work_schedules')->insert($d + ['assigned_by' => $request->user()->id, 'status' => 'Scheduled', 'created_at' => now()]);

        return back()->with('success', 'Shift assigned.');
    }

    public function cancel(int $id)
    {
        if (DB::table('attendance')->where('schedule_id', $id)->exists()) {
            return back()->with('error', 'This shift already has attendance and cannot be cancelled.');
        }
        DB::table('work_schedules')->where('id', $id)->update(['status' => 'Cancelled']);

        return back()->with('success', 'Shift cancelled.');
    }

    /** Lương giờ của ca. Ca cũ giữ giá đã chụp trong chấm công nên không bị ảnh hưởng. */
    public function updateShift(Request $request, int $id)
    {
        $d = $request->validate([
            'hourly_rate' => ['required', 'integer', 'min:1000', 'max:1000000'],
            'is_active' => ['required', Rule::in(['0', '1'])],
        ]);
        DB::table('shifts')->where('id', $id)->update($d);
        Audit::log('shift.update', 'shift', $id, 'rate '.$d['hourly_rate']);

        return back()->with('success', 'Shift updated. New check-ins use the new rate.');
    }
}
