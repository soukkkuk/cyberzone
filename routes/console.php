<?php

use App\Services\PlayRequestService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Hủy các yêu cầu máy đã giữ quá 10 phút (máy về Available).
// Website cũng tự làm việc này mỗi khi có người xem trạng thái máy,
// lệnh này chỉ để chạy định kỳ khi bật "php artisan schedule:work".
Artisan::command('cz:expire-requests', function (PlayRequestService $requests) {
    $this->info($requests->expireOverdue().' request(s) expired.');
})->purpose('Expire machine requests held longer than REQUEST_HOLD_MINUTES');

Schedule::command('cz:expire-requests')->everyMinute();

// Lượt đặt trước trễ quá 15 phút -> NoShow (website cũng tự làm khi có người xem lịch đặt)
Artisan::command('cz:expire-bookings', function (\App\Services\ReservationService $reservations) {
    $this->info($reservations->expireNoShows().' booking(s) marked NoShow.');
})->purpose('Mark bookings more than 15 minutes late as NoShow');

Schedule::command('cz:expire-bookings')->everyMinute();
