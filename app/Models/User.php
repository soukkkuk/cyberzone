<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;

/**
 * Bảng users: chỉ chứa thông tin đăng nhập. Họ tên nằm ở customers / employees.
 */
class User extends Authenticatable
{
    protected $fillable = ['role_id', 'email', 'password', 'status'];

    protected $hidden = ['password', 'remember_token'];

    /** Danh sách mã quyền, nạp một lần cho mỗi request. */
    private ?array $permissionCodes = null;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'last_login_at' => 'datetime',
        ];
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function customer()
    {
        return $this->hasOne(Customer::class);
    }

    public function employee()
    {
        return $this->hasOne(Employee::class);
    }

    public function isCustomer(): bool
    {
        return $this->role->code === 'CUSTOMER';
    }

    /** Admin, Manager, Staff được vào khu /admin. */
    public function isStaffSide(): bool
    {
        return in_array($this->role->code, ['ADMIN', 'MANAGER', 'STAFF'], true);
    }

    /** Trang đích sau khi đăng nhập. */
    public function homeRoute(): string
    {
        return $this->isStaffSide() ? 'admin.dashboard' : 'home';
    }

    public function displayName(): string
    {
        return $this->customer?->full_name ?? $this->employee?->full_name ?? $this->email;
    }

    /**
     * Quyền = quyền mặc định của vai trò (role_permissions)
     * + quyền cấp thêm (user_permissions), chỉ áp dụng cho Staff
     * và chỉ với quyền được phép cấp (is_staff_grantable = 1).
     */
    public function permissionCodes(): array
    {
        if ($this->permissionCodes !== null) {
            return $this->permissionCodes;
        }

        $codes = DB::table('role_permissions as rp')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('rp.role_id', $this->role_id)
            ->pluck('p.code')
            ->all();

        if ($this->role->code === 'STAFF') {
            $extra = DB::table('user_permissions as up')
                ->join('permissions as p', 'p.id', '=', 'up.permission_id')
                ->where('up.user_id', $this->id)
                ->where('p.is_staff_grantable', 1)
                ->pluck('p.code')
                ->all();

            $codes = array_values(array_unique(array_merge($codes, $extra)));
        }

        return $this->permissionCodes = $codes;
    }

    public function hasPermission(string $code): bool
    {
        return in_array($code, $this->permissionCodes(), true);
    }
}
