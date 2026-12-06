<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\BillingService;
use App\Services\PricingService;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Bảng giá (pricing.manage). Đổi giá = THÊM một phiên bản mới có ngày hiệu lực, không sửa dòng cũ.
 * Phiên đã mở giữ "ảnh chụp" giá cũ nên không bị ảnh hưởng.
 */
class PricingController extends Controller
{
    public function index(PricingService $pricing)
    {
        return view('admin.pricing.index', [
            'current' => $pricing->plansWithAvailability()->groupBy('type_name'),
            'history' => DB::table('pricing_plans as p')->join('computer_types as t', 't.id', '=', 'p.computer_type_id')
                ->orderByDesc('p.effective_from')->orderBy('t.id')->orderBy('p.plan_type')
                ->get(['p.*', 't.name as type_name']),
            'types' => DB::table('computer_types')->orderBy('id')->get(),
            'comboMinutes' => $pricing->comboMinutes(),
        ]);
    }

    public function store(Request $request, BillingService $billing, PricingService $pricing)
    {
        $data = $request->validate([
            'computer_type_id' => ['required', 'exists:computer_types,id'],
            'plan_type' => ['required', Rule::in(['Hourly', 'MorningCombo', 'NightCombo'])],
            'price' => ['required', 'integer', 'min:1000', 'max:10000000'],
            'effective_from' => ['required', 'date', 'after_or_equal:today'],
        ]);

        $isHourly = $data['plan_type'] === 'Hourly';
        $blockMinutes = $billing->blockMinutes();
        if ($isHourly && ($data['price'] * $blockMinutes) % 60 !== 0) {
            throw ValidationException::withMessages(['price' => "The hourly price must split evenly into {$blockMinutes}-minute blocks (e.g. divisible by 4)."]);
        }

        // Combo giữ nguyên khung giờ đã chốt (Câu 7b); chỉ đổi giá
        $window = $isHourly ? [null, null] : ($data['plan_type'] === 'MorningCombo' ? ['06:00:00', '18:00:00'] : ['18:00:00', '06:00:00']);

        if (DB::table('pricing_plans')->where('computer_type_id', $data['computer_type_id'])->where('plan_type', $data['plan_type'])
            ->where('effective_from', $data['effective_from'])->exists()) {
            throw ValidationException::withMessages(['effective_from' => 'A price for this package already starts on that day.']);
        }

        $id = DB::table('pricing_plans')->insertGetId([
            'computer_type_id' => $data['computer_type_id'],
            'plan_type' => $data['plan_type'],
            'price' => $data['price'],
            'window_start' => $window[0],
            'window_end' => $window[1],
            'effective_from' => $data['effective_from'],
            'is_active' => 1,
        ]);
        Audit::log('pricing.create', 'pricing_plan', $id, $data['plan_type'].' '.$data['price'].' from '.$data['effective_from']);

        return back()->with('success', 'New price saved. It applies to sessions opened from '.$data['effective_from'].'.');
    }
}
