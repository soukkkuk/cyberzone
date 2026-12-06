<?php

namespace App\Support;

/** Nhãn và màu hiển thị cho 4 trạng thái máy trong database. */
class MachineStatus
{
    public const LABELS = [
        'Available' => 'Available',
        'Reserved' => 'Reserved',
        'InUse' => 'In Use',
        'Maintenance' => 'Maintenance',
    ];

    public const COLORS = [
        'Available' => 'success',
        'Reserved' => 'warning',
        'InUse' => 'primary',
        'Maintenance' => 'secondary',
    ];

    public static function label(string $status): string
    {
        return self::LABELS[$status] ?? $status;
    }

    public static function color(string $status): string
    {
        return self::COLORS[$status] ?? 'secondary';
    }
}
