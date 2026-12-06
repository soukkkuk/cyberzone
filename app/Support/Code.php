<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class Code
{
    /**
     * Sinh mã chứng từ theo ngày: S261202-0001, INV261202-0001, PAY261202-0001...
     * Phải gọi bên trong transaction: lockForUpdate giữ chỗ để hai người bấm cùng lúc không trùng số.
     */
    public static function next(string $table, string $column, string $prefix): string
    {
        $base = $prefix.now()->format('ymd').'-';
        $last = DB::table($table)->where($column, 'like', $base.'%')->lockForUpdate()->max($column);
        $n = $last ? (int) substr($last, strlen($base)) + 1 : 1;

        return $base.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }

    /** Lấy câu báo lỗi do trigger trong database phát ra (SIGNAL SQLSTATE '45000'). */
    public static function dbMessage(QueryException $e): ?string
    {
        return ($e->errorInfo[0] ?? null) === '45000' ? ($e->errorInfo[2] ?? null) : null;
    }
}
