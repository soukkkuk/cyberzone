<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Tích điểm (ưu tiên 3, Câu 19b): mỗi 10.000 VND của một hóa đơn đã Paid = 1 điểm.
 * Chỉ khách thành viên; khách xem điểm và lịch sử, chưa có đổi điểm.
 * Gọi sau MỌI chỗ có thể làm hóa đơn thành Paid. Hàm an toàn khi gọi nhiều lần:
 * mỗi hóa đơn chỉ được cộng điểm một lần (kiểm tra point_transactions.invoice_id).
 */
class LoyaltyService
{
    public const VND_PER_POINT = 10000;

    public function awardForInvoice(int $invoiceId): int
    {
        return DB::transaction(function () use ($invoiceId) {
            $inv = DB::table('invoices')->where('id', $invoiceId)->lockForUpdate()->first();
            if (! $inv || $inv->status !== 'Paid' || ! $inv->customer_id) {
                return 0;
            }
            if (DB::table('point_transactions')->where('invoice_id', $invoiceId)->exists()) {
                return 0;
            }
            $points = intdiv((int) $inv->total_amount, self::VND_PER_POINT);
            if ($points <= 0) {
                return 0;
            }

            DB::table('point_transactions')->insert([
                'customer_id' => $inv->customer_id,
                'points' => $points,
                'reason' => 'Paid invoice '.$inv->invoice_code,
                'invoice_id' => $invoiceId,
                'created_at' => now(),
            ]);
            DB::table('customers')->where('id', $inv->customer_id)->increment('points', $points);

            return $points;
        });
    }
}
