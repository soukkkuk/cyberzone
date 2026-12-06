<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Khu "My account": chỉ tài khoản khách có hồ sơ customers. */
class EnsureCustomer
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()?->isCustomer() && $request->user()->customer, 403, 'This page is for CyberZone members.');

        return $next($request);
    }
}
