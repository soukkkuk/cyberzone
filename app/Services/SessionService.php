<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\User;
use App\Support\Code;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mở và kết thúc phiên chơi.
 *
 * Mở phiên (một transaction):  tạo play_sessions (trigger: máy -> InUse)
 *   -> nếu từ yêu cầu web: yêu cầu -> Approved
 *   -> tạo hóa đơn Open
 *   -> nếu combo: ghi thanh toán trả trước (ComboPrepaid)
 * Kết thúc phiên (một transaction): phiên -> Ended (trigger: máy -> Available ngay)
 *   -> chốt số tiền vào hóa đơn, hóa đơn -> Unpaid (trigger tự -> Paid nếu combo đã trả đủ)
 */
class SessionService
{
    public function __construct(
        private PricingService $pricing,
        private BillingService $billing,
        private PaymentService $payments,
        private WalletPinService $pins,
        private PlayRequestService $requests,
    ) {}

    /**
     * @param  array{computer_id:int, plan_type:string, customer_id:?int, guest_name:?string,
     *               request_id:?int, reservation_id?:?int, prepay_method:?string, pin:?string}  $in
     * @return int id phiên vừa mở
     */
    public function open(array $in, User $by): int
    {
        $this->requests->expireOverdue();
        $fail = fn (string $field, string $msg) => throw ValidationException::withMessages([$field => $msg]);

        $computer = DB::table('computers')->where('id', $in['computer_id'])->where('is_active', 1)->first()
            ?? $fail('computer', 'Machine not found.');

        $plans = $this->pricing->plansForType($computer->computer_type_id);
        $hourly = $plans->firstWhere('plan_type', 'Hourly') ?? $fail('plan_type', 'No hourly price is set for this zone.');
        $plan = $plans->firstWhere('plan_type', $in['plan_type']);
        if (! $plan || ! $plan->available) {
            $fail('plan_type', 'This package cannot be started at this time.');
        }
        $isCombo = $plan->plan_type !== 'Hourly';

        // Yêu cầu từ website (nếu có): phải còn Pending, đúng máy
        $request = null;
        if (! empty($in['request_id'])) {
            $request = DB::table('play_requests')->where('id', $in['request_id'])->first();
            if (! $request || $request->status !== 'Pending' || (int) $request->computer_id !== (int) $computer->id) {
                $fail('session', 'This request is no longer pending (it may have expired or been cancelled).');
            }
            $in['customer_id'] = $request->customer_id;
        }

        // Lượt đặt trước (Câu 20): khách của lượt đặt, đúng máy, trong cửa sổ giữ máy
        $reservation = null;
        if (! empty($in['reservation_id'])) {
            $reservation = app(ReservationService::class)->startable((int) $in['reservation_id']);
            if ((int) $reservation->computer_id !== (int) $computer->id) {
                $fail('session', 'This booking is for another machine.');
            }
            $in['customer_id'] = $reservation->customer_id;
        }

        $customer =! empty($in['customer_id']) ? Customer::with('tier')->find($in['customer_id']) : null;
        $guest = trim((string) ($in['guest_name'] ?? ''));
        if (! $customer && $guest === '') {
            $fail('member', 'Enter a member (phone or code) or a walk-in guest name.');
        }
        if ($customer) {
            if (DB::table('invoices')->where('customer_id', $customer->id)->where('status', 'Unpaid')->exists()) {
                $fail('member', 'This member has an unpaid invoice. Please collect it first.');
            }
            if (DB::table('play_sessions')->where('customer_id', $customer->id)->where('status', 'Active')->exists()) {
                $fail('member', 'This member is already playing on another machine.');
            }
        }

        // Máy đang được giữ cho lượt đặt của khách khác -> không mở cho người này
        app(ReservationService::class)->assertNotHeldForOthers($computer->id, $customer?->id);

        $method = null;
        if ($isCombo) {
            $method = $in['prepay_method'] ?? null;
            if (! in_array($method, ['Cash', 'Wallet'], true)) {
                $fail('prepay_method', 'Choose how the combo is paid.');
            }
            if ($method === 'Wallet') {
                if (! $customer) {
                    $fail('prepay_method', 'Walk-in guests cannot pay by wallet.');
                }
                $balance = (int) DB::table('wallets')->where('customer_id', $customer->id)->value('balance');
                if ($balance < $plan->price) {
                    $fail('prepay_method', 'Wallet balance ('.number_format($balance).' VND) is not enough for this combo.');
                }
                $this->pins->verify($customer->id, $in['pin'] ?? null); // ngoài transaction: lưu được số lần sai
            }
        }

        try {
            return DB::transaction(function () use ($computer, $request, $reservation, $customer, $guest, $plan, $hourly, $isCombo, $method, $by) {
                $status = DB::table('computers')->where('id', $computer->id)->lockForUpdate()->value('status');
                if ($request) {
                    $still = DB::table('play_requests')->where('id', $request->id)->lockForUpdate()->value('status');
                    if ($still !== 'Pending') {
                        throw ValidationException::withMessages(['session' => 'This request is no longer pending.']);
                    }
                } elseif ($status !== 'Available') {
                    throw ValidationException::withMessages(['computer' => 'This machine is not available ('.$status.').']);
                }

                $now = now();
                $sessionId = DB::table('play_sessions')->insertGetId([
                    'session_code' => Code::next('play_sessions', 'session_code', 'S'),
                    'computer_id' => $computer->id,
                    'customer_id' => $customer?->id,
                    'guest_name' => $customer ? null : $guest,
                    'request_id' => $request?->id,
                    'opened_by' => $by->id,
                    'plan_type' => $plan->plan_type,
                    // "ảnh chụp" giá tại thời điểm mở phiên
                    'hourly_rate' => $hourly->price,
                    'combo_price' => $isCombo ? $plan->price : null,
                    'combo_end_at' => $isCombo ? $now->copy()->addMinutes($this->pricing->comboMinutes()) : null,
                    'discount_percent' => $customer?->tier->discount_percent ?? 0,
                    'started_at' => $now,
                    'status' => 'Active',
                ]);

                if ($request) {
                    DB::table('play_requests')->where('id', $request->id)
                        ->update(['status' => 'Approved', 'handled_by' => $by->id, 'handled_at' => $now]);
                }
                if ($reservation) {
                    $used = DB::table('reservations')->where('id', $reservation->id)->where('status', 'Booked')->update(['status' => 'Used']);
                    if (! $used) {
                        throw ValidationException::withMessages(['session' => 'This booking is no longer active.']);
                    }
                }

                $comboPrice = $isCombo ? (int) $plan->price : 0;
                $invoiceId = DB::table('invoices')->insertGetId([
                    'invoice_code' => Code::next('invoices', 'invoice_code', 'INV'),
                    'session_id' => $sessionId,
                    'customer_id' => $customer?->id,
                    'play_amount' => $comboPrice,
                    'total_amount' => $comboPrice,
                    'status' => 'Open',
                ]);

                if ($isCombo) {
                    $this->payments->record($invoiceId, $method, $comboPrice, 'ComboPrepaid', $by->id, $method === 'Wallet');
                }

                return $sessionId;
            });
        } catch (QueryException $e) {
            report($e);
            throw ValidationException::withMessages(['session' => Code::dbMessage($e) ?? 'The session could not be opened. Please try again.']);
        }
    }

    /** @return int id hóa đơn của phiên */
    public function end(int $sessionId, User $by): int
    {
        return DB::transaction(function () use ($sessionId, $by) {
            $session = DB::table('play_sessions')->where('id', $sessionId)->lockForUpdate()->first();
            if (! $session || $session->status !== 'Active') {
                throw ValidationException::withMessages(['session' => 'This session has already ended.']);
            }

            // Câu 9: còn đơn đồ ăn chưa giao / chưa hủy thì không cho kết thúc
            $openOrders = DB::table('orders')->where('session_id', $sessionId)
                ->whereIn('status', ['Pending', 'Confirmed'])->lockForUpdate()->pluck('order_code');
            if ($openOrders->isNotEmpty()) {
                throw ValidationException::withMessages(['session' => 'Deliver or cancel these orders first: '.$openOrders->implode(', ').'.']);
            }

            $q = $this->billing->quote($session, now());

            DB::table('play_sessions')->where('id', $sessionId)->update([
                'status' => 'Ended',
                'ended_at' => $q['ended_at'],
                'billed_minutes' => $q['billed_minutes'],
                'closed_by' => $by->id,
            ]);

            $invoice = DB::table('invoices')->where('session_id', $sessionId)->lockForUpdate()->first();
            DB::table('invoices')->where('id', $invoice->id)->update([
                'play_amount' => $q['play_amount'],
                'product_amount' => $q['product_amount'],
                'discount_amount' => $q['discount_amount'],
                'total_amount' => $q['total_amount'],
                'status' => 'Unpaid', // trigger tự chuyển Paid nếu tiền combo đã trả đủ
                'finalized_at' => now(),
            ]);

            // combo đã trả trước đủ -> trigger vừa chuyển Paid -> cộng điểm
            app(LoyaltyService::class)->awardForInvoice($invoice->id);

            return $invoice->id;
        });
    }
}
