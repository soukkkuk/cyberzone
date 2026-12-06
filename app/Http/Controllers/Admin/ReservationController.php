<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ReservationService;
use Illuminate\Support\Facades\DB;

/** Nhân viên xem lượt đặt trước, bắt đầu phiên khi khách đến, hủy hộ khách (request.handle). */
class ReservationController extends Controller
{
    public function index(ReservationService $reservations)
    {
        $reservations->expireNoShows();
        $base = fn () => DB::table('reservations as r')->join('computers as c', 'c.id', '=', 'r.computer_id')
            ->join('customers as cu', 'cu.id', '=', 'r.customer_id')
            ->select('r.*', 'c.code', 'cu.full_name', 'cu.customer_code', 'cu.phone');

        return view('admin.reservations.index', [
            'upcoming' => $base()->where('r.status', 'Booked')->orderBy('r.reserved_from')->get()
                ->each(fn ($r) => $r->can_start = now()->gte(\Illuminate\Support\Carbon::parse($r->reserved_from)->subMinutes(ReservationService::HOLD_BEFORE_MINUTES))),
            'recent' => $base()->where('r.status', '<>', 'Booked')->orderByDesc('r.reserved_from')->limit(20)->get(),
        ]);
    }

    public function cancel(int $id, ReservationService $reservations)
    {
        $ok = $reservations->cancel($id);

        return back()->with($ok ? 'success' : 'error', $ok ? 'Booking cancelled.' : 'This booking is no longer active.');
    }
}
