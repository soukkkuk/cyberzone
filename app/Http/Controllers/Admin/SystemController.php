<?php

namespace App\Http\Controllers\Admin;

use App\Support\Audit;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Cấu hình hệ thống (system.config) và nhật ký thao tác (audit.view). */
class SystemController extends Controller
{
    /**
     * Ô nào sửa được và điều kiện của nó. Các ô còn lại chỉ xem:
     *  - BILLING_BLOCK_MINUTES: giá giờ trong database được kiểm tra chia hết cho khối 15 phút
     *  - TIMEZONE, CURRENCY: đổi sẽ làm sai toàn bộ dữ liệu ngày giờ / tiền đã có
     */
    private const EDITABLE = [
        'REQUEST_HOLD_MINUTES' => ['integer', 'min:1', 'max:60'],
        'WALLET_PIN_MAX_FAILS' => ['integer', 'min:3', 'max:10'],
        'COMBO_DURATION_MINUTES' => ['integer', 'min:60', 'max:720', 'multiple_of:15'],
    ];

    public function settings()
    {
        return view('admin.system.settings', [
            'settings' => DB::table('system_settings as s')->leftJoin('users as u', 'u.id', '=', 's.updated_by')
                ->orderBy('s.setting_key')->get(['s.*', 'u.email as updated_email']),
            'editable' => array_keys(self::EDITABLE),
        ]);
    }

    public function updateSetting(Request $request, string $key)
    {
        if (! isset(self::EDITABLE[$key])) {
            throw ValidationException::withMessages(['value' => $key.' is read-only.']);
        }
        $d = $request->validate(['value' => ['required', ...self::EDITABLE[$key]]]);
        $old = DB::table('system_settings')->where('setting_key', $key)->value('setting_value');
        DB::table('system_settings')->where('setting_key', $key)->update(['setting_value' => (string) $d['value'], 'updated_by' => $request->user()->id]);
        Audit::log('system.config', 'setting', null, "$key: $old -> {$d['value']}");

        return back()->with('success', "$key updated.");
    }

    public function audit(Request $request)
    {
        return view('admin.system.audit', [
            'logs' => DB::table('audit_logs as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')
                ->when($request->filled('action'), fn ($q) => $q->where('a.action', 'like', $request->query('action').'%'))
                ->when($request->filled('user'), fn ($q) => $q->where('u.email', 'like', '%'.$request->query('user').'%'))
                ->orderByDesc('a.id')
                ->select('a.*', 'u.email')
                ->paginate(30)->withQueryString(),
            'actions' => DB::table('audit_logs')->distinct()->orderBy('action')->pluck('action'),
        ]);
    }
}
