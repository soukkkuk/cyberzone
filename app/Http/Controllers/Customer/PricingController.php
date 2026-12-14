<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Services\PricingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PricingController extends Controller
{
    public function index(Request $request, PricingService $pricing)
    {
        $comboHours = $pricing->comboMinutes() / 60;

        // Nhóm theo khu máy: mỗi khu có Hourly, MorningCombo, NightCombo.
        // Với mỗi combo tính thêm: tiền nếu chơi cùng số giờ theo giá giờ, và % tiết kiệm.
        $zones = $pricing->plansWithAvailability()->groupBy('type_name')->map(function ($plans) use ($comboHours) {
            $hourly = $plans->firstWhere('plan_type', 'Hourly');
            $combos = $plans->where('plan_type', '<>', 'Hourly')->values()->each(function ($p) use ($hourly, $comboHours) {
                $p->hourly_equivalent = $hourly ? (int) round($hourly->price * $comboHours) : null;
                $p->saving_percent = $p->hourly_equivalent ? (int) round(($p->hourly_equivalent - $p->price) * 100 / $p->hourly_equivalent) : 0;
            });
            $best = $combos->sortByDesc('saving_percent')->first();

            return (object) [
                'code' => $plans->first()->type_code,
                'name' => $plans->first()->type_name,
                'description' => $plans->first()->type_description,
                'hourly' => $hourly,
                'combos' => $combos,
                'best_id' => $best?->id,
            ];
        });

        $customer = $request->user()?->customer;

        return view('customer.pricing', [
            'zones' => $zones,
            'comboHours' => $comboHours,
            'tiers' => DB::table('membership_tiers')->orderBy('min_total_topup')->get(),
            'blockMinutes' => (int) DB::table('system_settings')->where('setting_key', 'BILLING_BLOCK_MINUTES')->value('setting_value'),
            'myTierId' => $customer?->tier_id,
            'myTopup' => $customer ? (int) $customer->total_topup : null,
        ]);
    }
}
