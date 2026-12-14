<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ReplenishmentService;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Báo cáo. Mỗi tab có quyền riêng:
 *  revenue (report.revenue) · sessions (report.sessions) · inventory (report.inventory)
 *  payroll (report.revenue + payroll.view) · sop (report.revenue)
 */
class ReportController extends Controller
{
    private const TABS = [
        'revenue' => 'report.revenue',
        'profit' => 'report.revenue',
        'sessions' => 'report.sessions',
        'inventory' => 'report.inventory',
        'payroll' => 'payroll.view',
        'sop' => 'report.revenue',
    ];

    public function __construct(private ReportService $reports) {}

    public function index(Request $request, ReplenishmentService $planning)
    {
        $user = $request->user();
        $allowed = array_keys(array_filter(self::TABS, fn ($perm) => $user->hasPermission($perm)));
        abort_if($allowed === [], 403);
        $tab = in_array($request->query('tab'), $allowed, true) ? $request->query('tab') : $allowed[0];

        // Mặc định: 28 ngày trọn trước hôm nay + hôm nay
        $from = $request->filled('from') ? Carbon::parse($request->query('from'))->startOfDay() : today()->subDays(28);
        $to = $request->filled('to') ? Carbon::parse($request->query('to'))->addDay()->startOfDay() : today()->addDay();
        if ($to->lte($from)) {
            [$from, $to] = [$to->copy()->subDay(), $from->copy()->addDay()];
        }

        $data = match ($tab) {
            'revenue' => [
                'daily' => $this->reports->revenue($from, $to, $request->query('group') === 'month' ? 'month' : 'day'),
                'cash' => $this->reports->cashFlow($from, $to),
                'byTier' => $this->reports->revenueByTier($from, $to),
                'top' => $this->reports->topProducts($from, $to),
            ],
            'profit' => ['pl' => $this->reports->profitAndLoss((int) $request->query('year', now()->year)), 'year' => (int) $request->query('year', now()->year)],
            'sessions' => ['s' => $this->reports->sessions($from, $to)],
            'inventory' => ['inv' => $this->reports->inventory($from, $to), 'top' => $this->reports->topProducts($from, $to)],
            'payroll' => ['cost' => $this->reports->payrollCost((int) $request->query('year', now()->year)), 'year' => (int) $request->query('year', now()->year)],
            'sop' => ['sop' => $this->reports->sop($planning)],
        };

        return view('admin.reports.index', $data + [
            'tab' => $tab,
            'tabs' => $allowed,
            'from' => $from,
            'to' => $to->copy()->subDay(),
        ]);
    }
}
