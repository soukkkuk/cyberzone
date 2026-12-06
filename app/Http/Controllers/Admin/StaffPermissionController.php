<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Manager cấp thêm quyền cho từng Staff (staff.permission.assign).
 * Chỉ trong 12 quyền is_staff_grantable = 1; ai cấp được lưu ở user_permissions.granted_by.
 */
class StaffPermissionController extends Controller
{
    public function index()
    {
        return view('admin.staff-permissions.index', [
            'staff' => DB::table('users as u')->join('roles as r', 'r.id', '=', 'u.role_id')
                ->leftJoin('employees as e', 'e.user_id', '=', 'u.id')
                ->where('r.code', 'STAFF')->orderBy('u.email')
                ->get(['u.id', 'u.email', 'u.status', 'e.full_name', 'e.employee_code']),
            'grantable' => DB::table('permissions')->where('is_staff_grantable', 1)->orderBy('module')->orderBy('code')->get(),
            'granted' => DB::table('user_permissions')->get()->groupBy('user_id')->map(fn ($g) => $g->pluck('permission_id')->all()),
        ]);
    }

    public function update(Request $request, int $userId)
    {
        $isStaff = DB::table('users as u')->join('roles as r', 'r.id', '=', 'u.role_id')->where('u.id', $userId)->where('r.code', 'STAFF')->exists();
        abort_unless($isStaff, 404);

        $grantableIds = DB::table('permissions')->where('is_staff_grantable', 1)->pluck('id')->all();
        $chosen = $request->validate([
            'permissions' => ['array'],
            'permissions.*' => ['integer', Rule::in($grantableIds)],
        ])['permissions'] ?? [];

        DB::transaction(function () use ($userId, $chosen, $request) {
            $current = DB::table('user_permissions')->where('user_id', $userId)->pluck('permission_id')->all();
            DB::table('user_permissions')->where('user_id', $userId)->whereNotIn('permission_id', $chosen)->delete();
            foreach (array_diff($chosen, $current) as $pid) {
                DB::table('user_permissions')->insert(['user_id' => $userId, 'permission_id' => $pid, 'granted_by' => $request->user()->id, 'granted_at' => now()]);
            }
            $codes = DB::table('permissions')->whereIn('id', $chosen)->pluck('code')->implode(', ');
            Audit::log('staff.permission.assign', 'user', $userId, $codes ?: '(none)');
        });

        return back()->with('success', 'Extra permissions saved. They apply from the staff member\'s next click.');
    }
}
