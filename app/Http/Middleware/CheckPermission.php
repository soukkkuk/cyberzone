<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Dùng trên route: ->middleware('permission:computer.view')
 * Không đủ quyền thì trả lỗi 403, dù người dùng gõ thẳng địa chỉ.
 */
class CheckPermission
{
    public function handle(Request $request, Closure $next, string $permission)
    {
        abort_unless($request->user()?->hasPermission($permission), 403, 'You do not have permission to access this page.');

        return $next($request);
    }
}
