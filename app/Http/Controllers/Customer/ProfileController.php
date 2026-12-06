<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Hồ sơ khách: sửa thông tin, đổi mật khẩu, đặt / đổi PIN ví. */
class ProfileController extends Controller
{
    public function edit(Request $request)
    {
        $customer = $request->user()->customer()->with(['tier', 'wallet'])->firstOrFail();

        return view('customer.profile', ['customer' => $customer, 'email' => $request->user()->email]);
    }

    public function update(Request $request)
    {
        $customer = $request->user()->customer;
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'regex:/^0[0-9]{9}$/', Rule::unique('customers', 'phone')->ignore($customer->id)],
        ], ['phone.regex' => 'The phone number must have 10 digits and start with 0.']);

        $customer->update($data);

        return back()->with('success', 'Profile updated.');
    }

    public function password(Request $request)
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'min:8', 'different:current_password'],
        ]);

        $request->user()->update(['password' => $request->input('password')]); // model tự băm
        $request->session()->regenerate();

        return back()->with('success', 'Password changed.');
    }

    /** Đặt / đổi PIN ví: xác nhận bằng mật khẩu đăng nhập. Đổi PIN thì mở khóa và xóa số lần sai. */
    public function pin(Request $request)
    {
        $request->validate([
            'pin_password' => ['required', 'current_password'],
            'pin' => ['required', 'digits:6', 'confirmed'],
        ], [
            'pin_password.current_password' => 'The password is incorrect.',
            'pin.digits' => 'The PIN must be exactly 6 digits.',
        ]);

        // PIN quá dễ đoán (PIN 123456 của tài khoản demo có sẵn vẫn dùng được cho đến khi khách đổi)
        if (preg_match('/^(\d)\1{5}$/', $request->input('pin')) || in_array($request->input('pin'), ['123456', '654321', '012345'], true)) {
            throw ValidationException::withMessages(['pin' => 'This PIN is too easy to guess. Please choose another one.']);
        }

        DB::table('wallets')->where('customer_id', $request->user()->customer->id)->update([
            'pin_hash' => Hash::make($request->input('pin')),
            'pin_failed_count' => 0,
            'pin_locked_until' => null,
        ]);

        return back()->with('success', 'Wallet PIN saved.');
    }
}
