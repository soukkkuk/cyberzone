<?php

namespace App\Services;

use Carbon\CarbonInterface;

/**
 * Mã check-in 6 số đổi mỗi ngày, hiển thị ở quầy.
 * Khách nhập mã khi gửi yêu cầu máy để chứng minh đang có mặt tại quán.
 *
 * Mã được TÍNH ra từ ngày + khóa bí mật của ứng dụng (APP_KEY) bằng HMAC,
 * nên không cần lưu vào database và không cần ai đổi mã thủ công.
 * Không biết APP_KEY thì không đoán được mã của ngày mai.
 */
class CheckinCodeService
{
    public function today(): string
    {
        return $this->forDate(now());
    }

    public function forDate(CarbonInterface $date): string
    {
        $hash = hash_hmac('sha256', 'checkin|'.$date->toDateString(), (string) config('app.key'));

        return str_pad((string) (hexdec(substr($hash, 0, 8)) % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public function verify(?string $input): bool
    {
        return hash_equals($this->today(), trim((string) $input));
    }
}
