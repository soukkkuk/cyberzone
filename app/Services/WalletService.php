<?php

namespace App\Services;

use App\Models\Customer;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Mọi thay đổi số dư ví đều đi qua đây: thêm MỘT dòng vào sổ cái wallet_transactions.
 * Trigger trong database sẽ tự cập nhật wallets.balance (và customers.total_topup nếu là nạp tiền),
 * đồng thời chặn số dư âm. Code không bao giờ UPDATE trực tiếp wallets.balance.
 */
class WalletService
{
    public const TOPUP_MIN = 10000;
    public const TOPUP_MAX = 5000000;
    public const TOPUP_STEP = 1000;

    /**
     * Nạp tiền (online mô phỏng hoặc tiền mặt tại quầy).
     *
     * @return array{txn_id:int, balance:int, new_tier:?string}
     */
    public function topUp(Customer $customer, string $type, int $amount, int $byUserId, string $note): array
    {
        if (! in_array($type, ['TopUpOnline', 'TopUpCash'], true)) {
            throw new InvalidArgumentException('Unknown top-up type');
        }
        if ($amount < self::TOPUP_MIN || $amount > self::TOPUP_MAX || $amount % self::TOPUP_STEP !== 0) {
            throw new InvalidArgumentException('Invalid top-up amount');
        }

        return DB::transaction(function () use ($customer, $type, $amount, $byUserId, $note) {
            $txnId = DB::table('wallet_transactions')->insertGetId([
                'customer_id' => $customer->id,
                'txn_type' => $type,
                'amount' => $amount,
                'note' => $note,
                'created_by' => $byUserId,
                'created_at' => now(),
            ]);

            return [
                'txn_id' => $txnId,
                'balance' => (int) DB::table('wallets')->where('customer_id', $customer->id)->value('balance'),
                'new_tier' => $this->refreshTier($customer->id),
            ];
        });
    }

    public const ADJUST_MAX = 10000000;

    /**
     * Manager điều chỉnh ví (AdjustmentIn = cộng, AdjustmentOut = trừ), bắt buộc lý do.
     * Điều chỉnh KHÔNG tính vào tổng nạp nên không ảnh hưởng hạng thành viên.
     * Trừ quá số dư -> trigger báo "Insufficient wallet balance".
     *
     * @return int số dư mới
     */
    public function adjust(Customer $customer, string $direction, int $amount, string $reason, int $byUserId): int
    {
        if (! in_array($direction, ['In', 'Out'], true) || $amount < 1 || $amount > self::ADJUST_MAX || trim($reason) === '') {
            throw new InvalidArgumentException('Invalid adjustment');
        }

        DB::table('wallet_transactions')->insert([
            'customer_id' => $customer->id,
            'txn_type' => 'Adjustment'.$direction,
            'amount' => $direction === 'In' ? $amount : -$amount,
            'note' => $reason,
            'created_by' => $byUserId,
            'created_at' => now(),
        ]);

        return (int) DB::table('wallets')->where('customer_id', $customer->id)->value('balance');
    }

    /**
     * Nâng hạng theo tổng tiền nạp tích lũy (chỉ nâng, không hạ).
     * Ngưỡng đọc từ bảng membership_tiers nên đổi ngưỡng không cần sửa code.
     *
     * @return string|null tên hạng mới nếu vừa được nâng
     */
    public function refreshTier(int $customerId): ?string
    {
        $row = DB::table('customers as c')
            ->join('membership_tiers as t', 't.id', '=', 'c.tier_id')
            ->where('c.id', $customerId)
            ->lockForUpdate()
            ->first(['c.total_topup', 't.min_total_topup as current_min']);

        $best = DB::table('membership_tiers')
            ->where('min_total_topup', '<=', $row->total_topup)
            ->orderByDesc('min_total_topup')
            ->first();

        if (! $best || $best->min_total_topup <= $row->current_min) {
            return null;
        }

        DB::table('customers')->where('id', $customerId)->update(['tier_id' => $best->id, 'updated_at' => now()]);

        return $best->name;
    }

    /** Hạng kế tiếp và số tiền còn phải nạp để lên hạng (null nếu đã cao nhất). */
    public function nextTier(Customer $customer): ?object
    {
        $next = DB::table('membership_tiers')
            ->where('min_total_topup', '>', $customer->total_topup)
            ->orderBy('min_total_topup')
            ->first();

        if ($next) {
            $next->remaining = $next->min_total_topup - $customer->total_topup;
        }

        return $next;
    }
}
