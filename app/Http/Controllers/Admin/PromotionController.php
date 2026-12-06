<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PromotionService;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Khuyến mãi / chiến dịch Marketing (promotion.manage) và áp mã tại quầy (invoice.view). */
class PromotionController extends Controller
{
    public function index(PromotionService $promotions)
    {
        return view('admin.promotions.index', ['promotions' => $promotions->effectiveness()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $id = DB::table('promotions')->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
        Audit::log('promotion.create', 'promotion', $id, $data['code']);

        return back()->with('success', 'Promotion '.$data['code'].' created.');
    }

    public function update(Request $request, int $id)
    {
        $promo = DB::table('promotions')->find($id) ?? abort(404);
        $used = DB::table('invoices')->where('promotion_id', $id)->exists();

        if ($used) {
            // đã dùng: chỉ đổi tên, ngày kết thúc, bật/tắt (giữ nguyên cách tính để báo cáo đúng)
            $data = $request->validate([
                'name' => ['required', 'string', 'max:100'],
                'end_date' => ['required', 'date', 'after_or_equal:'.$promo->start_date],
                'is_active' => ['required', Rule::in(['0', '1'])],
            ]);
        } else {
            $data = $this->validated($request, $id);
        }
        DB::table('promotions')->where('id', $id)->update($data + ['updated_at' => now()]);
        Audit::log('promotion.update', 'promotion', $id);

        return back()->with('success', 'Promotion updated.'.($used ? ' (Discount rules are locked because the code was already used.)' : ''));
    }

    /** Nhân viên áp mã cho hóa đơn Unpaid tại quầy. */
    public function applyToInvoice(Request $request, int $invoiceId, PromotionService $promotions)
    {
        $d = $request->validate(['promo_code' => ['required', 'string', 'max:30']]);
        $discount = $promotions->apply($invoiceId, $d['promo_code']);

        return back()->with('success', 'Code applied: −'.number_format($discount).' VND.');
    }

    private function validated(Request $request, ?int $id = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'alpha_num', 'max:30', Rule::unique('promotions', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:100'],
            'discount_type' => ['required', Rule::in(['Percent', 'Fixed'])],
            'discount_value' => ['required', 'integer', 'min:1'],
            'applies_to' => ['required', Rule::in(['Play', 'Product', 'All'])],
            'min_amount' => ['required', 'integer', 'min:0'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'is_active' => ['required', Rule::in(['0', '1'])],
        ]);
        if ($data['discount_type'] === 'Percent' && $data['discount_value'] > 100) {
            throw ValidationException::withMessages(['discount_value' => 'A percent discount cannot exceed 100.']);
        }

        return $data;
    }
}
