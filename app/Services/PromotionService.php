<?php

namespace App\Services;

use App\Support\Audit;
use App\Support\Code;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mã khuyến mãi (Câu 17: bảng promotions làm "chiến dịch"; nhân viên VÀ khách đều nhập được mã).
 *  - Chỉ áp cho hóa đơn Unpaid, mỗi hóa đơn tối đa 1 mã (invoices.promotion_id), không cộng dồn mã.
 *  - Mã phải đang bật và hôm nay nằm trong [start_date, end_date].
 *  - Phần áp dụng: Play = tiền chơi, Product = đồ ăn uống, All = cả hai (sau giảm giá thành viên).
 *  - Điều kiện: phần áp dụng >= min_amount.
 *  - Percent: giảm floor(phần áp dụng × % / 100) ; Fixed: giảm tối đa bằng phần áp dụng.
 *  - Sau khi giảm, tổng mới không được nhỏ hơn số đã trả (ví dụ combo trả trước).
 *  Giá trị mã đã từng được dùng thì không sửa được (để báo cáo hiệu quả tính lại đúng).
 */
class PromotionService
{
    public function findUsable(string $code): object
    {
        $promo = DB::table('promotions')->where('code', strtoupper(trim($code)))->first();
        if (! $promo || ! $promo->is_active) {
            throw ValidationException::withMessages(['promo_code' => 'This promotion code does not exist or is turned off.']);
        }
        $today = today()->toDateString();
        if ($today < $promo->start_date || $today > $promo->end_date) {
            throw ValidationException::withMessages(['promo_code' => 'This code is valid from '.$promo->start_date.' to '.$promo->end_date.'.']);
        }

        return $promo;
    }

    /** Phần tiền mã được tính trên (không âm). */
    public function base(object $promo, object $invoice, int $memberDiscount = 0): int
    {
        return match ($promo->applies_to) {
            'Play' => max(0, (int) $invoice->play_amount - $memberDiscount),
            'Product' => (int) $invoice->product_amount,
            default => max(0, (int) $invoice->play_amount + (int) $invoice->product_amount - $memberDiscount),
        };
    }

    public function discountFor(object $promo, int $base): int
    {
        return $promo->discount_type === 'Percent'
            ? intdiv($base * (int) $promo->discount_value, 100)
            : min((int) $promo->discount_value, $base);
    }

    /** @return int số tiền được giảm thêm */
    public function apply(int $invoiceId, string $code, ?int $onlyCustomerId = null): int
    {
        $promo = $this->findUsable($code);

        try {
            return DB::transaction(function () use ($invoiceId, $promo, $onlyCustomerId) {
                $inv = DB::table('invoices')->where('id', $invoiceId)->lockForUpdate()->first() ?? abort(404);
                if ($onlyCustomerId !== null && (int) $inv->customer_id !== $onlyCustomerId) {
                    abort(404);
                }
                if ($inv->status !== 'Unpaid') {
                    throw ValidationException::withMessages(['promo_code' => 'A code can only be used on an unpaid invoice.']);
                }
                if ($inv->promotion_id) {
                    throw ValidationException::withMessages(['promo_code' => 'This invoice already uses a promotion code.']);
                }

                // giảm giá thành viên đã có trong discount_amount (chỉ trên tiền chơi)
                $base = $this->base($promo, $inv, (int) $inv->discount_amount);
                if ($base < (int) $promo->min_amount) {
                    throw ValidationException::withMessages(['promo_code' => 'This code needs at least '.number_format($promo->min_amount).' VND of '.strtolower($promo->applies_to === 'All' ? 'purchase' : $promo->applies_to).'.']);
                }
                $discount = $this->discountFor($promo, $base);
                if ($discount <= 0) {
                    throw ValidationException::withMessages(['promo_code' => 'This code gives no discount on this invoice.']);
                }
                $newTotal = (int) $inv->total_amount - $discount;
                if ($newTotal < (int) $inv->paid_amount) {
                    throw ValidationException::withMessages(['promo_code' => 'The discount would be larger than what is still to pay.']);
                }

                DB::table('invoices')->where('id', $invoiceId)->update([
                    'promotion_id' => $promo->id,
                    'discount_amount' => (int) $inv->discount_amount + $discount,
                    'total_amount' => $newTotal,
                    // nếu combo trả trước đã đủ tổng mới -> trigger payments không chạy, nên tự đóng ở đây
                    'status' => $newTotal === (int) $inv->paid_amount ? 'Paid' : 'Unpaid',
                    'paid_at' => $newTotal === (int) $inv->paid_amount ? now() : null,
                ]);
                Audit::log('promotion.apply', 'invoice', $invoiceId, $promo->code.' -'.$discount);
                app(LoyaltyService::class)->awardForInvoice($invoiceId); // nếu mã làm hóa đơn thành Paid

                return $discount;
            });
        } catch (QueryException $e) {
            throw ValidationException::withMessages(['promo_code' => Code::dbMessage($e) ?? 'The code could not be applied.']);
        }
    }

    /** Báo cáo hiệu quả: số hóa đơn, tiền đã giảm (tính lại theo đúng công thức), doanh thu. */
    public function effectiveness()
    {
        $promos = DB::table('promotions')->orderByDesc('start_date')->get();
        $invoices = DB::table('invoices as i')->leftJoin('play_sessions as s', 's.id', '=', 'i.session_id')
            ->whereNotNull('i.promotion_id')
            ->get(['i.*', 's.combo_price', 's.discount_percent'])->groupBy('promotion_id');

        return $promos->each(function ($p) use ($invoices) {
            $list = $invoices[$p->id] ?? collect();
            $p->used = $list->count();
            $p->paid = $list->where('status', 'Paid')->count();
            $p->revenue = (int) $list->where('status', 'Paid')->sum('total_amount');
            // tổng giảm của mã = discount_amount − giảm thành viên; mã Play/All tính trên tiền đã trừ giảm thành viên
            $p->discount_given = (int) $list->sum(fn ($i) => $this->promoPart($p, $i));
        });
    }

    /**
     * Phần giảm của mã = discount_amount − giảm thành viên.
     * Giảm thành viên tính lại từ "ảnh chụp" của phiên: % giảm × (tiền chơi − giá combo), giống BillingService.
     */
    private function promoPart(object $promo, object $inv): int
    {
        $timeCharge = max(0, (int) $inv->play_amount - (int) ($inv->combo_price ?? 0));
        $member = intdiv($timeCharge * (int) ($inv->discount_percent ?? 0), 100);

        return max(0, (int) $inv->discount_amount - $member);
    }
}
