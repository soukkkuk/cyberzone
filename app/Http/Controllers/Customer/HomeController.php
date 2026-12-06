<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Services\PricingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HomeController extends Controller
{
    public function index(Request $request, PricingService $pricing)
    {
        // Khách chỉ thấy dữ liệu của chính mình: lấy từ user đang đăng nhập, không nhận id từ URL
        $customer = $request->user()?->customer?->load(['tier', 'wallet']);

        $machines = DB::table('computers')->where('is_active', 1);

        return view('customer.home', [
            'customer' => $customer,
            'totalMachines' => (clone $machines)->count(),
            'availableMachines' => (clone $machines)->where('status', 'Available')->count(),
            'zones' => DB::table('computer_types as t')
                ->leftJoin('computers as c', fn ($j) => $j->on('c.computer_type_id', '=', 't.id')->where('c.is_active', 1))
                ->groupBy('t.id', 't.code', 't.name', 't.description')
                ->orderBy('t.id')
                ->get(['t.id', 't.code', 't.name', 't.description', DB::raw('COUNT(c.id) as machines')]),
            'hourly' => $pricing->currentPlans()->where('plan_type', 'Hourly')->keyBy('computer_type_id'),
        ]);
    }
}
