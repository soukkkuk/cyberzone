<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Ghi nhật ký thao tác quan trọng vào audit_logs (Admin xem bằng quyền audit.view). */
class Audit
{
    public static function log(string $action, ?string $entityType = null, ?int $entityId = null, ?string $detail = null): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'detail' => $detail,
            'ip_address' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
