<?php

namespace App\Support;

/** Tên hiển thị của gói chơi. Database giữ mã cũ (NightCombo) nhưng website gọi là "Evening combo". */
class PlanType
{
    public const ORDER = ['Hourly', 'MorningCombo', 'NightCombo'];

    public const LABELS = [
        'Hourly' => 'Pay by the hour',
        'MorningCombo' => 'Morning combo',
        'NightCombo' => 'Evening combo',
    ];

    public const SHORT = [
        'Hourly' => 'Hourly',
        'MorningCombo' => 'Morning combo',
        'NightCombo' => 'Evening combo',
    ];

    public static function label(string $type): string
    {
        return self::LABELS[$type] ?? $type;
    }

    public static function short(string $type): string
    {
        return self::SHORT[$type] ?? $type;
    }
}
