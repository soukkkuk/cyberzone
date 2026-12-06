<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\CustomerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Đăng ký trên web chỉ tạo tài khoản KHÁCH. */
class RegisterController extends Controller
{
    public function create()
    {
        return view('auth.register');
    }

    public function store(Request $request, CustomerService $customers)
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'regex:/^0[0-9]{9}$/', 'unique:customers,phone'],
            'email' => ['required', 'email', 'max:120', 'unique:users,email'],
            'password' => ['required', 'confirmed', 'min:8'],
        ], [
            'phone.regex' => 'The phone number must have 10 digits and start with 0.',
        ]);

        $customer = $customers->register($data['full_name'], $data['phone'], $data['email'], $data['password']);

        Auth::loginUsingId($customer->user_id);
        $request->session()->regenerate();

        return redirect()->route('home')->with('success', 'Welcome to CyberZone! Your account is ready.');
    }
}
