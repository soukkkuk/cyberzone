<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Services\ReservationService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Khách đặt trước máy (Câu 20). */
class ReservationController extends Controller
{
    public function __construct(private ReservationService $reservations) {}

    public function index(Request $request)
    {
        $customer = $request->user()->customer;
        $this->reservations->expireNoShows();

        return view('customer.reservations.index', [
            'mine' => DB::table('reservations as r')->join('computers as c', 'c.id', '=', 'r.computer_id')
                ->where('r.customer_id', $customer->id)->orderByDesc('r.reserved_from')->limit(10)
                ->get(['r.*', 'c.code']),
            'blockReason' => $this->reservations->blockReason($customer),
            'computers' => DB::table('computers as c')->join('computer_types as t', 't.id', '=', 'c.computer_type_id')
                ->where('c.is_active', 1)->orderBy('t.id')->orderBy('c.code')->get(['c.id', 'c.code', 't.name as zone']),
            // khung giờ đã có người đặt (3 ngày tới), để khách tránh chọn trùng
            'taken' => DB::table('reservations as r')->join('computers as c', 'c.id', '=', 'r.computer_id')
                ->where('r.status', 'Booked')->where('r.reserved_to', '>', now())
                ->orderBy('c.code')->orderBy('r.reserved_from')->get(['c.code', 'r.reserved_from', 'r.reserved_to'])->groupBy('code'),
            // Ô chọn giờ của trình duyệt đếm bước 15 phút TỪ giá trị min, nên min phải rơi đúng mốc :00/:15/:30/:45
            // (ví dụ 11:01 + 60 phút = 12:01 -> làm tròn lên 12:15), nếu không trình duyệt chặn cả giờ chẵn như 13:00.
            'earliest' => $this->quarter(now()->addMinutes(ReservationService::MIN_LEAD_MINUTES), up: true),
            'latest' => $this->quarter(now()->addDays(ReservationService::MAX_DAYS_AHEAD), up: false),
            'rules' => [
                'days' => ReservationService::MAX_DAYS_AHEAD, 'lead' => ReservationService::MIN_LEAD_MINUTES,
                'min' => ReservationService::MIN_HOURS, 'max' => ReservationService::MAX_HOURS,
                'grace' => ReservationService::GRACE_MINUTES,
            ],
        ]);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'computer_id' => ['required', 'integer', 'exists:computers,id'],
            'reserved_from' => ['required', 'date'],
            'hours' => ['required', 'integer'],
        ]);
        $this->reservations->create($request->user()->customer, (int) $d['computer_id'], Carbon::parse($d['reserved_from']), (int) $d['hours']);

        return redirect()->route('my.reservations')->with('success', 'Booked. Please arrive on time: the machine is released '.ReservationService::GRACE_MINUTES.' minutes after the start.');
    }

    /** Làm tròn lên / xuống mốc 15 phút (bỏ giây). */
    private function quarter(Carbon $t, bool $up): Carbon
    {
        $t = $t->copy()->second(0);
        $rest = $t->minute % 15;
        if ($rest === 0) {
            return $t;
        }

        return $up ? $t->addMinutes(15 - $rest) : $t->subMinutes($rest);
    }

    public function cancel(Request $request, int $id)
    {
        $ok = $this->reservations->cancel($id, $request->user()->customer->id);

        return back()->with($ok ? 'success' : 'error', $ok ? 'Booking cancelled.' : 'This booking can no longer be cancelled.');
    }
}
