<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tính tiền phiên chơi (BR05). Chỉ TÍNH, không ghi gì vào database.
 *
 *  - Theo giờ: số khối 15 phút (làm tròn lên) x (giá giờ / 4).
 *  - Combo: giá combo (đã trả trước) + phần quá 3 tiếng tính như theo giờ.
 *  - Giảm giá thành viên (%) chỉ áp cho phần tính theo giờ, không áp cho giá combo và đồ ăn.
 *  - Giá giờ, giá combo, % giảm lấy từ "ảnh chụp" lưu trong play_sessions lúc mở phiên,
 *    nên đổi bảng giá sau đó không làm sai hóa đơn của phiên đang chạy.
 */
class BillingService
{
    public function blockMinutes(): int
    {
        return (int) (DB::table('system_settings')->where('setting_key', 'BILLING_BLOCK_MINUTES')->value('setting_value') ?: 15);
    }

    /** @return array{0:int,1:int} [số khối, số tiền] */
    public function hourlyCharge(int $seconds, int $hourlyRate): array
    {
        if ($seconds <= 0) {
            return [0, 0];
        }
        $blockSeconds = $this->blockMinutes() * 60;
        $blocks = intdiv($seconds + $blockSeconds - 1, $blockSeconds); // làm tròn lên

        return [$blocks, $blocks * intdiv($hourlyRate * $this->blockMinutes(), 60)];
    }

    /**
     * Báo giá của một phiên nếu kết thúc lúc $end.
     *
     * @param  object  $session  một dòng play_sessions
     */
    public function quote(object $session, CarbonInterface $end): array
    {
        $start = Carbon::parse($session->started_at);
        // CHECK trong database đòi ended_at > started_at
        $end = Carbon::parse($end)->max($start->copy()->addSecond());
        $seconds = (int) $start->diffInSeconds($end);
        $block = $this->blockMinutes();

        if ($session->plan_type === 'Hourly') {
            [$blocks, $timeCharge] = $this->hourlyCharge($seconds, (int) $session->hourly_rate);
            $comboPrice = 0;
            $billedMinutes = $blocks * $block;
            $overtimeBlocks = 0;
        } else {
            $comboEnd = Carbon::parse($session->combo_end_at);
            $overtimeSeconds = max(0, (int) $comboEnd->diffInSeconds($end, false));
            [$overtimeBlocks, $timeCharge] = $this->hourlyCharge($overtimeSeconds, (int) $session->hourly_rate);
            $comboPrice = (int) $session->combo_price;
            $billedMinutes = (int) $start->diffInMinutes($comboEnd) + $overtimeBlocks * $block;
        }

        $discount = intdiv($timeCharge * (int) $session->discount_percent, 100);
        $product = (int) DB::table('orders')->where('session_id', $session->id)->where('status', 'Completed')->sum('total_amount');
        $play = $comboPrice + $timeCharge;

        return [
            'ended_at' => $end,
            'elapsed_seconds' => $seconds,
            'billed_minutes' => $billedMinutes,
            'overtime_blocks' => $overtimeBlocks,
            'combo_price' => $comboPrice,
            'time_charge' => $timeCharge,
            'play_amount' => $play,
            'product_amount' => $product,
            'discount_amount' => $discount,
            'total_amount' => $play + $product - $discount,
        ];
    }
}
