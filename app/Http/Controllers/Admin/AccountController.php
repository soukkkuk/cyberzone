<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Admin quản trị tài khoản (account.*): tạo tài khoản NỘI BỘ (Admin / Manager / Staff) với mật khẩu tạm,
 * đặt lại mật khẩu, khóa / mở khóa. Tài khoản khách do khách tự đăng ký hoặc nhân viên tạo tại quầy.
 * Không xóa tài khoản (giữ lịch sử thao tác); muốn chặn thì khóa.
 */
class AccountController extends Controller
{
    public function index(Request $request)
    {
        $role = $request->query('role');

        return view('admin.accounts.index', [
            'users' => DB::table('users as u')->join('roles as r', 'r.id', '=', 'u.role_id')
                ->leftJoin('employees as e', 'e.user_id', '=', 'u.id')
                ->leftJoin('customers as c', 'c.user_id', '=', 'u.id')
                ->when($role, fn ($q) => $q->where('r.code', $role))
                ->when($request->filled('q'), fn ($q) => $q->where('u.email', 'like', '%'.$request->query('q').'%'))
                ->orderBy('r.id')->orderBy('u.email')
                ->select('u.id', 'u.email', 'u.status', 'u.last_login_at', 'u.created_at', 'r.code as role_code', 'r.name as role',
                    DB::raw('COALESCE(e.full_name, c.full_name) AS person'), 'e.employee_code', 'c.customer_code')
                ->paginate(25)->withQueryString(),
            'roles' => DB::table('roles')->orderBy('id')->get(),
            'role' => $role,
        ]);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'email' => ['required', 'email', 'max:120', 'unique:users,email'],
            'role_code' => ['required', Rule::in(['ADMIN', 'MANAGER', 'STAFF'])],
        ]);
        $temp = Str::password(10, symbols: false);
        $id = DB::table('users')->insertGetId([
            'role_id' => DB::table('roles')->where('code', $d['role_code'])->value('id'),
            'email' => $d['email'],
            'password' => Hash::make($temp),
            'status' => 'Active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Audit::log('account.create', 'user', $id, $d['email'].' as '.$d['role_code']);

        return back()->with('success', "Account {$d['email']} created. Link it to an employee profile on the Employees page.")
            ->with('temp_password', $temp)->with('temp_for', $d['email']);
    }

    public function resetPassword(int $id)
    {
        $user = DB::table('users')->find($id) ?? abort(404);
        $temp = Str::password(10, symbols: false);
        DB::table('users')->where('id', $id)->update(['password' => Hash::make($temp), 'remember_token' => null, 'updated_at' => now()]);
        Audit::log('account.reset_password', 'user', $id, $user->email);

        return back()->with('success', 'Password reset.')->with('temp_password', $temp)->with('temp_for', $user->email);
    }

    public function toggleLock(Request $request, int $id)
    {
        abort_if($id === $request->user()->id, 422, 'You cannot lock your own account.');
        $user = DB::table('users')->find($id) ?? abort(404);
        $new = $user->status === 'Active' ? 'Locked' : 'Active';
        DB::table('users')->where('id', $id)->update(['status' => $new, 'remember_token' => null, 'updated_at' => now()]);
        Audit::log($new === 'Locked' ? 'account.lock' : 'account.unlock', 'user', $id, $user->email);

        return back()->with('success', $user->email.($new === 'Locked' ? ' is locked. They are logged out at their next click.' : ' is unlocked.'));
    }

    /** Ma trận quyền: CHỈ XEM (Câu 18 = A). */
    public function roles()
    {
        return view('admin.accounts.roles', [
            'roles' => DB::table('roles')->orderBy('id')->get(),
            'permissions' => DB::table('permissions')->orderBy('id')->get()->groupBy('module'),
            'matrix' => DB::table('role_permissions')->get()->groupBy('permission_id')->map(fn ($r) => $r->pluck('role_id')->all()),
        ]);
    }
}
