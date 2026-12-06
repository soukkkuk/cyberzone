<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CheckinCodeService;
use App\Services\PlayRequestService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request, PlayRequestService $requests, CheckinCodeService $checkin)
    {
        $requests->expireOverdue();
        $user = $request->user();

        // Số máy theo trạng thái: chỉ truy vấn khi người dùng có quyền xem
        $machineStats = $user->hasPermission('report.dashboard')
            ? DB::table('computers')->where('is_active', 1)
                ->select('status', DB::raw('COUNT(*) as total'))
                ->groupBy('status')
                ->pluck('total', 'status')
            : null;

        // Chỉ số vận hành (report.dashboard) - Staff cũng thấy
        $ops = $user->hasPermission('report.dashboard') ? [
            'active_sessions' => DB::table('play_sessions')->where('status', 'Active')->count(),
            'open_orders' => DB::table('orders')->whereIn('status', ['Pending', 'Confirmed'])->count(),
            'unpaid' => DB::table('invoices')->where('status', 'Unpaid')->count(),
            'unpaid_amount' => (int) DB::table('invoices')->where('status', 'Unpaid')->sum(DB::raw('total_amount - paid_amount')),
            'low_stock' => DB::table('products')->where('product_kind', 'Stock')->where('status', 'Active')->whereColumn('stock_qty', '<', 'reorder_level')->count(),
            'sessions_today' => DB::table('play_sessions')->where('started_at', '>=', today())->count(),
        ] : null;

        // Doanh thu: chỉ người có report.revenue (Manager), Staff không thấy
        $money = $user->hasPermission('report.revenue') ? [
            'today' => (int) DB::table('invoices')->where('status', 'Paid')->where('paid_at', '>=', today())->sum('total_amount'),
            'yesterday' => (int) DB::table('invoices')->where('status', 'Paid')->whereBetween('paid_at', [today()->subDay(), today()])->sum('total_amount'),
            'month' => (int) DB::table('invoices')->where('status', 'Paid')->where('paid_at', '>=', today()->startOfMonth())->sum('total_amount'),
            'last7' => DB::table('invoices')->where('status', 'Paid')->where('paid_at', '>=', today()->subDays(6))
                ->groupBy('d')->orderBy('d')->selectRaw('DATE(paid_at) AS d, SUM(total_amount) AS total')->pluck('total', 'd'),
        ] : null;

        return view('admin.dashboard', [
            'ops' => $ops,
            'money' => $money,
            'machineStats' => $machineStats,
            // Mã check-in chỉ cho người xử lý yêu cầu máy (Staff, Manager)
            'checkinCode' => $user->hasPermission('request.handle') ? $checkin->today() : null,
            'pendingRequests' => $user->hasPermission('request.handle')
                ? DB::table('play_requests')->where('status', 'Pending')->count()
                : null,
        ]);
    }
}
