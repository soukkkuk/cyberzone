<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Services\PricingService;
use Illuminate\Support\Facades\DB;

class PricingController extends Controller
{
    public function index(PricingService $pricing)
    {
        return view('customer.pricing', [
            // Nhóm theo khu máy: mỗi khu có Hourly, MorningCombo, NightCombo
            'zones' => $pricing->plansWithAvailability()->groupBy('type_name'),
            'comboHours' => $pricing->comboMinutes() / 60,
            'tiers' => DB::table('membership_tiers')->orderBy('min_total_topup')->get(),
            'blockMinutes' => (int) DB::table('system_settings')->where('setting_key', 'BILLING_BLOCK_MINUTES')->value('setting_value'),
        ]);
    }
}
