<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\MembershipTier;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Tạo thành viên: dùng chung cho đăng ký trên web và đăng ký tại quầy. */
class CustomerService
{
    /**
     * Tạo users (vai trò CUSTOMER) + customers trong MỘT transaction.
     * Ví (wallets) do trigger trg_customers_ai tự tạo với số dư 0, chưa có PIN.
     */
    public function register(string $fullName, string $phone, string $email, string $password): Customer
    {
        return DB::transaction(function () use ($fullName, $phone, $email, $password) {
            $user = User::create([
                'role_id' => Role::where('code', 'CUSTOMER')->value('id'),
                'email' => $email,
                'password' => $password, // model tự băm (hash)
                'status' => 'Active',
            ]);

            return Customer::create([
                'user_id' => $user->id,
                'customer_code' => $this->nextCode(),
                'full_name' => $fullName,
                'phone' => $phone,
                'tier_id' => MembershipTier::where('code', 'BRONZE')->value('id'),
            ]);
        }, 3);
    }

    /** Mã tiếp theo: CUS0001, CUS0002, ... (khóa để hai người đăng ký cùng lúc không trùng mã) */
    private function nextCode(): string
    {
        $last = Customer::where('customer_code', 'like', 'CUS%')
            ->lockForUpdate()
            ->selectRaw('MAX(CAST(SUBSTRING(customer_code, 4) AS UNSIGNED)) as n')
            ->value('n');

        return 'CUS'.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }
}
