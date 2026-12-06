<?php

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureCustomer;
use App\Http\Middleware\EnsureStaffArea;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // routes/api.php: JSON cho JavaScript, dùng nhóm "web" để biết ai đang đăng nhập
        then: function () {
            Route::middleware('web')->prefix('api')->name('api.')->group(base_path('routes/api.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [EnsureAccountActive::class]);

        $middleware->alias([
            'permission' => CheckPermission::class,
            'staff' => EnsureStaffArea::class,
            'customer' => EnsureCustomer::class,
        ]);

        // Đã đăng nhập mà mở /login hoặc /register thì chuyển về đúng khu vực
        $middleware->redirectUsersTo(fn (Request $request) => route($request->user()->homeRoute()));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
