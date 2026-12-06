<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Tài khoản bị khóa (Locked) sẽ bị đăng xuất ngay ở lần bấm tiếp theo. */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user() && $request->user()->status !== 'Active') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'This account has been locked.']);
        }

        return $next($request);
    }
}
