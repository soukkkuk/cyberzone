<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Khu /admin: chỉ Admin, Manager, Staff. */
class EnsureStaffArea
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()?->isStaffSide(), 403, 'This area is for CyberZone staff only.');

        return $next($request);
    }
}
