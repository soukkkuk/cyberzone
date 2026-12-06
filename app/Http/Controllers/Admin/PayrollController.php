<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PayrollService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PayrollController extends Controller
{
    public function __construct(private PayrollService $payroll) {}

    public function index(Request $request)
    {
        $month = $request->filled('month') ? Carbon::parse($request->query('month').'-01') : now()->startOfMonth()->subMonth();

        $rows = DB::table('payrolls as p')->join('employees as e', 'e.id', '=', 'p.employee_id')
            ->join('positions as po', 'po.id', '=', 'e.position_id')
            ->where('p.pay_year', $month->year)->where('p.pay_month', $month->month)
            ->orderBy('e.employee_code')
            ->get(['p.*', 'e.employee_code', 'e.full_name', 'po.name as position']);

        return view('admin.payroll.index', ['month' => $month, 'rows' => $rows]);
    }

    public function calculate(Request $request)
    {
        $d = $request->validate(['month' => ['required', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m')]]);
        $m = Carbon::parse($d['month'].'-01');
        $r = $this->payroll->calculate($m->year, $m->month);

        return redirect()->route('admin.payroll', ['month' => $d['month']])
            ->with('success', "{$r['calculated']} payroll(s) calculated as Draft".($r['skipped'] ? ", {$r['skipped']} already confirmed (unchanged)." : '.'));
    }

    public function show(int $id)
    {
        $p = DB::table('payrolls as p')->join('employees as e', 'e.id', '=', 'p.employee_id')
            ->leftJoin('users as u', 'u.id', '=', 'p.confirmed_by')
            ->where('p.id', $id)->first(['p.*', 'e.employee_code', 'e.full_name', 'u.email as confirmed_email']);
        abort_unless($p, 404);

        return view('admin.payroll.show', [
            'p' => $p,
            'adjustments' => DB::table('payroll_adjustments as a')->join('users as u', 'u.id', '=', 'a.created_by')
                ->where('a.payroll_id', $id)->orderBy('a.id')->get(['a.*', 'u.email']),
            'byShift' => DB::table('attendance as a')->join('shifts as s', 's.id', '=', 'a.shift_id')
                ->where('a.employee_id', $p->employee_id)->whereIn('a.status', ['Closed', 'Adjusted'])
                ->whereYear('a.work_date', $p->pay_year)->whereMonth('a.work_date', $p->pay_month)
                ->groupBy('s.name', 'a.hourly_rate_applied')
                ->get(['s.name', 'a.hourly_rate_applied', DB::raw('COUNT(*) AS shifts'), DB::raw('SUM(a.worked_minutes) AS minutes'),
                    DB::raw('SUM(ROUND(a.worked_minutes * a.hourly_rate_applied / 60)) AS pay')]),
        ]);
    }

    public function adjust(Request $request, int $id)
    {
        $d = $request->validate([
            'adj_type' => ['required', Rule::in(['Bonus', 'Deduction'])],
            'amount' => ['required', 'integer', 'min:1', 'max:100000000'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);
        $this->payroll->addAdjustment($id, $d['adj_type'], (int) $d['amount'], $d['reason'], $request->user()->id);

        return back()->with('success', $d['adj_type'].' added.');
    }

    public function confirm(Request $request, int $id)
    {
        $this->payroll->confirm($id, $request->user()->id);

        return back()->with('success', 'Payroll confirmed and locked.');
    }
}
