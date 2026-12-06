<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\BillingService;
use App\Services\PlayRequestService;
use App\Services\PricingService;
use App\Services\SessionService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    public function __construct(
        private SessionService $sessions,
        private BillingService $billing,
        private PlayRequestService $requests,
    ) {}

    /** Sơ đồ phòng máy: 25 máy, phiên đang chạy, tiền tạm tính. */
    public function index()
    {
        return view('admin.sessions.index', ['zones' => $this->floor()->groupBy('zone')]);
    }

    /** JSON cho JavaScript: cập nhật sơ đồ mỗi 15 giây. */
    public function floorJson()
    {
        return response()->json([
            'machines' => $this->floor()->map(fn ($m) => [
                'code' => $m->code,
                'status' => $m->status,
                'estimate' => $m->quote['total_amount'] ?? null,
            ])->values(),
            'updated_at' => now()->format('H:i:s'),
        ]);
    }

    /** Form mở phiên: từ một yêu cầu web (?request=ID) hoặc tại quầy (?computer=PC05). */
    public function create(Request $request, PricingService $pricing)
    {
        $this->requests->expireOverdue();
        $playRequest = null;
        $computer = null;

        if ($request->filled('request')) {
            $playRequest = DB::table('play_requests as r')
                ->join('customers as cu', 'cu.id', '=', 'r.customer_id')
                ->join('membership_tiers as t', 't.id', '=', 'cu.tier_id')
                ->where('r.id', $request->integer('request'))
                ->first(['r.*', 'cu.full_name', 'cu.customer_code', 'cu.phone', 't.name as tier_name', 't.discount_percent']);
            if (! $playRequest || $playRequest->status !== 'Pending') {
                return redirect()->route('admin.requests')->with('error', 'This request is no longer pending.');
            }
            $computer = DB::table('computers')->find($playRequest->computer_id);
        } elseif ($request->filled('reservation')) {
            $booking = DB::table('reservations as r')->join('customers as cu', 'cu.id', '=', 'r.customer_id')
                ->join('membership_tiers as t', 't.id', '=', 'cu.tier_id')
                ->where('r.id', $request->integer('reservation'))->where('r.status', 'Booked')
                ->first(['r.*', 'cu.full_name', 'cu.customer_code', 'cu.phone', 't.name as tier_name', 't.discount_percent']);
            if (! $booking) {
                return redirect()->route('admin.reservations')->with('error', 'This booking is no longer active.');
            }
            $computer = DB::table('computers')->find($booking->computer_id);
        } elseif ($request->filled('computer')) {
            $computer = DB::table('computers')->where('code', $request->query('computer'))->where('is_active', 1)->first();
        }

        return view('admin.sessions.create', [
            'playRequest' => $playRequest,
            'booking' => $booking ?? null,
            'holding' => $computer ? app(\App\Services\ReservationService::class)->holding($computer->id) : null,
            'computer' => $computer,
            'available' => DB::table('computers')->where('status', 'Available')->where('is_active', 1)->orderBy('code')->pluck('code'),
            'plans' => $computer ? $pricing->plansForType($computer->computer_type_id) : collect(),
            'comboHours' => $pricing->comboMinutes() / 60,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'computer' => ['required', 'string'],
            'plan_type' => ['required', Rule::in(['Hourly', 'MorningCombo', 'NightCombo'])],
            'request_id' => ['nullable', 'integer'],
            'reservation_id' => ['nullable', 'integer'],
            'member' => ['nullable', 'string', 'max:120'],
            'guest_name' => ['nullable', 'string', 'max:100'],
            'prepay_method' => ['nullable', Rule::in(['Cash', 'Wallet'])],
            'pin' => ['nullable', 'digits:6'],
        ]);

        $computer = DB::table('computers')->where('code', $data['computer'])->first();
        if (! $computer) {
            throw ValidationException::withMessages(['computer' => 'Machine not found.']);
        }

        $customerId = null;
        if (empty($data['request_id']) && empty($data['reservation_id']) && filled($data['member'] ?? null)) {
            $customerId = $this->findMember($data['member'])?->id
                ?? throw ValidationException::withMessages(['member' => 'No member found with this phone, code or email.']);
        }

        // Trừ ví khi trả combo cần quyền payment.wallet
        if (($data['prepay_method'] ?? null) === 'Wallet') {
            abort_unless($request->user()->hasPermission('payment.wallet'), 403);
        }

        $sessionId = $this->sessions->open([
            'computer_id' => $computer->id,
            'plan_type' => $data['plan_type'],
            'customer_id' => $customerId,
            'guest_name' => $data['guest_name'] ?? null,
            'request_id' => $data['request_id'] ?? null,
            'reservation_id' => $data['reservation_id'] ?? null,
            'prepay_method' => $data['prepay_method'] ?? null,
            'pin' => $data['pin'] ?? null,
        ], $request->user());

        $code = DB::table('play_sessions')->where('id', $sessionId)->value('session_code');

        return redirect()->route('admin.sessions')->with('success', "Session {$code} started on {$computer->code}.");
    }

    /** Xem trước số tiền trước khi kết thúc phiên. */
    public function confirmEnd(int $id)
    {
        $session = $this->sessionRow($id);
        if ($session->status !== 'Active') {
            return redirect()->route('admin.sessions')->with('error', 'This session has already ended.');
        }

        return view('admin.sessions.end', [
            's' => $session,
            'q' => $this->billing->quote($session, now()),
            'openOrders' => app(\App\Services\OrderService::class)->openOrdersOfSession($id),
        ]);
    }

    public function end(Request $request, int $id)
    {
        $invoiceId = $this->sessions->end($id, $request->user());

        return redirect()->route('admin.invoices.show', $invoiceId)->with('success', 'Session ended. The machine is available again.');
    }

    private function sessionRow(int $id): object
    {
        $row = DB::table('play_sessions as s')
            ->join('computers as c', 'c.id', '=', 's.computer_id')
            ->leftJoin('customers as cu', 'cu.id', '=', 's.customer_id')
            ->where('s.id', $id)
            ->first(['s.*', 'c.code as computer_code', 'cu.full_name', 'cu.customer_code']);
        abort_unless($row, 404);

        return $row;
    }

    private function findMember(string $term): ?Customer
    {
        $term = trim($term);

        return Customer::where('phone', $term)
            ->orWhere('customer_code', strtoupper($term))
            ->orWhereIn('user_id', DB::table('users')->where('email', $term)->select('id'))
            ->first();
    }

    private function floor(): Collection
    {
        $this->requests->expireOverdue();

        $sessions = DB::table('play_sessions as s')
            ->leftJoin('customers as cu', 'cu.id', '=', 's.customer_id')
            ->where('s.status', 'Active')
            ->get(['s.*', 'cu.full_name', 'cu.customer_code'])
            ->keyBy('computer_id');
        $bookings = app(\App\Services\ReservationService::class)->nextBookings(); // lượt đặt trong 24 giờ tới

        return DB::table('computers as c')
            ->join('computer_types as t', 't.id', '=', 'c.computer_type_id')
            ->where('c.is_active', 1)
            ->orderBy('t.id')->orderBy('c.code')
            ->get(['c.id', 'c.code', 'c.status', 't.name as zone'])
            ->each(function ($m) use ($sessions, $bookings) {
                $m->session = $sessions[$m->id] ?? null;
                $m->quote = $m->session ? $this->billing->quote($m->session, now()) : null;
                $m->next_booking = $bookings[$m->id] ?? null;
            });
    }
}
