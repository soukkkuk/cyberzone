<?php

use App\Http\Controllers\Admin\SessionController;
use App\Http\Controllers\Customer\MachineController;
use App\Http\Controllers\Customer\PlayRequestController;
use Illuminate\Support\Facades\Route;

// Endpoint JSON cho JavaScript. Đường dẫn bắt đầu bằng /api, tên route bắt đầu bằng "api."
// Dùng chung phiên đăng nhập với website (đăng ký trong bootstrap/app.php).
Route::get('/machines', [MachineController::class, 'status'])->name('machines');

Route::get('/admin/floor', [SessionController::class, 'floorJson'])
    ->middleware(['auth', 'staff', 'permission:session.view'])->name('admin.floor');

Route::middleware(['auth', 'customer', 'permission:self.request_pc'])->group(function () {
    Route::get('/my/request', [PlayRequestController::class, 'status'])->name('my.request');
});
