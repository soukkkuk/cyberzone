<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Kiểm tra PIN ví khi nhân viên trừ ví hộ khách tại quầy.
 * Sai quá WALLET_PIN_MAX_FAILS lần (mặc định 5) thì khóa PIN trong LOCK_MINUTES phút.
 *
 * LƯU Ý: gọi hàm này TRƯỚC (bên ngoài) transaction thanh toán, để số lần nhập sai
 * vẫn được lưu lại kể cả khi thanh toán bị hủy.
 */
class WalletPinService
{
    public const LOCK_MINUTES = 15;

    public function verify(int $customerId, ?string $pin): void
    {
        $wallet = DB::table('wallets')->where('customer_id', $customerId)->first();

        if (! $wallet || ! $wallet->pin_hash) {
            throw ValidationException::withMessages(['pin' => 'This member has not set a wallet PIN yet. Please pay by cash.']);
        }
        if ($wallet->pin_locked_until && now()->lt($wallet->pin_locked_until)) {
            throw ValidationException::withMessages(['pin' => 'The wallet PIN is locked until '.substr($wallet->pin_locked_until, 11, 5).' after too many wrong attempts.']);
        }

        if (Hash::check((string) $pin, $wallet->pin_hash)) {
            DB::table('wallets')->where('customer_id', $customerId)->update(['pin_failed_count' => 0, 'pin_locked_until' => null]);

            return;
        }

        $max = (int) (DB::table('system_settings')->where('setting_key', 'WALLET_PIN_MAX_FAILS')->value('setting_value') ?: 5);
        $fails = $wallet->pin_failed_count + 1;

        if ($fails >= $max) {
            DB::table('wallets')->where('customer_id', $customerId)
                ->update(['pin_failed_count' => 0, 'pin_locked_until' => now()->addMinutes(self::LOCK_MINUTES)]);
            throw ValidationException::withMessages(['pin' => 'Wrong PIN. The wallet PIN is now locked for '.self::LOCK_MINUTES.' minutes.']);
        }

        DB::table('wallets')->where('customer_id', $customerId)->update(['pin_failed_count' => $fails]);
        throw ValidationException::withMessages(['pin' => 'Wrong PIN. '.($max - $fails).' attempt(s) left.']);
    }
}
