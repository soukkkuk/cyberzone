<?php

namespace App\Support;

/** Màu huy chương của hạng thành viên (dùng chung cho Pricing, Ví, Home). Hạng lạ dùng màu xám mặc định. */
class TierStyle
{
    public const CLASSES = ['BRONZE' => 'tier-bronze', 'SILVER' => 'tier-silver', 'GOLD' => 'tier-gold'];

    public static function css(?string $code): string
    {
        return self::CLASSES[$code] ?? 'tier-default';
    }
}
