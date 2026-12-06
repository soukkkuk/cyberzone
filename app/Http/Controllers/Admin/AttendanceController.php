<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AttendanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Chấm công: tự chấm (attendance.self) và quản lý (attendance.manage). */
class AttendanceController extends Controller
{
    public function __construct(private AttendanceService $attendance) {}

    // ---------- Chấm công của tôi ----------
    public function mine(Request $request)
    {
        $employee = $this->employee($request);

        return view('admin.attendance.mine', [
            'employee' => $employee,
            'open' => $employee ? DB::table('attendance as a')->join('shifts as s', 's.id', '=', 'a.shift_id')
                ->where('a.employee_id', $employee->id)->where('a.status', 'Open')->first(['a.*', 's.name as shift']) : null,
            'next' => $employee ? $this->attendance->checkInnableSchedule($employee->id) : null,
            'upcoming' => $employee ? DB::table('work_schedules as w')->join('shifts as s', 's.id', '=', 'w.shift_id')
                ->where('w.employee_id', $employee->id)->where('w.status', 'Scheduled')->where('w.work_date', '>=', today()->subDay())
                ->orderBy('w.work_date')->orderBy('s.start_time')->limit(10)->get(['w.work_date', 's.name', 's.start_time', 's.end_time']) : collect(),
            'recent' => $employee ? DB::table('attendance as a')->join('shifts as s', 's.id', '=', 'a.shift_id')
                ->where('a.employee_id', $employee->id)->orderByDesc('a.check_in')->limit(15)->get(['a.*', 's.name as shift']) : collect(),
        ]);
    }

    public function checkIn(Request $request)
    {
        $this->attendance->checkIn($this->employee($request)?->id ?? abort(403));

        return back()->with('success', 'Checked in at '.now()->format('H:i').'. Have a good shift!');
    }

    public function checkOut(Request $request)
    {
        $minutes = $this->attendance->checkOut($this->employee($request)?->id ?? abort(403));

        return back()->with('success', 'Checked out. Worked '.intdiv($minutes, 60).'h '.($minutes % 60).'m.');
    }

    // ---------- Quản lý chấm công ----------
    public function index(Request $request)
    {
        $month = $request->filled('month') ? Carbon::parse($request->query('month').'-01') : now()->startOfMonth();

        return view('admin.attendance.index', [
            'month' => $month,
            'employees' => DB::table('employees')->where('status', '<>', 'Resigned')->orderBy('employee_code')->get(['id', 'employee_code', 'full_name']),
            'shifts' => DB::table('shifts')->where('is_active', 1)->orderBy('id')->get(),
            'records' => DB::table('attendance as a')->join('employees as e', 'e.id', '=', 'a.employee_id')
                ->join('shifts as s', 's.id', '=', 'a.shift_id')
                ->whereYear('a.work_date', $month->year)->whereMonth('a.work_date', $month->month)
                ->when($request->filled('employee'), fn ($q) => $q->where('a.employee_id', $request->integer('employee')))
                ->orderByDesc('a.work_date')->orderByDesc('a.check_in')
                ->select('a.*', 'e.employee_code', 'e.full_name', 's.name as shift')
                ->paginate(30)->withQueryString(),
        ]);
    }

    public function manual(Request $request)
    {
        $d = $request->validate([
            'employee_id' => ['required', 'exists:employees,id'],
            'shift_id' => ['required', 'exists:shifts,id'],
            'work_date' => ['required', 'date', 'before_or_equal:today'],
            'check_in' => ['required', 'date'],
            'check_out' => ['required', 'date'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);
        $this->attendance->addManual((int) $d['employee_id'], (int) $d['shift_id'], $d['work_date'], $d['check_in'], $d['check_out'], $d['reason'], $request->user()->id);

        return back()->with('success', 'Attendance recorded.');
    }

    public function adjust(Request $request, int $id)
    {
        $d = $request->validate([
            'check_in' => ['required', 'date'],
            'check_out' => ['required', 'date'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);
        $this->attendance->adjust($id, $d['check_in'], $d['check_out'], $d['reason'], $request->user()->id);

        return back()->with('success', 'Attendance adjusted.');
    }

    private function employee(Request $request): ?object
    {
        return DB::table('employees')->where('user_id', $request->user()->id)->where('status', 'Working')->first();
    }
}
