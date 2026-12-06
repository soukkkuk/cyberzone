<?php

namespace App\Services;

use App\Models\Computer;
use App\Models\Customer;
use App\Models\PlayRequest;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Yêu cầu dùng máy của khách (Pending -> Approved / Rejected / Cancelled / Expired).
 * Trạng thái máy (Reserved / Available) do trigger trong database tự đổi theo yêu cầu.
 */
class PlayRequestService
{
    public function __construct(
        private CheckinCodeService $checkin,
        private PricingService $pricing,
    ) {}

    public function holdMinutes(): int
    {
        return (int) (DB::table('system_settings')->where('setting_key', 'REQUEST_HOLD_MINUTES')->value('setting_value') ?: 10);
    }

    /**
     * Chuyển các yêu cầu Pending đã quá hạn giữ máy sang Expired (trigger trả máy về Available).
     * Được gọi mỗi khi có người xem trạng thái máy, nên không cần chạy lịch nền vẫn đúng.
     */
    public function expireOverdue(): int
    {
        return DB::table('play_requests')
            ->where('status', 'Pending')
            ->where('expires_at', '<=', now())
            ->update(['status' => 'Expired', 'handled_at' => now()]);
    }

    public function pendingFor(Customer $customer): ?PlayRequest
    {
        return PlayRequest::with('computer')
            ->where('customer_id', $customer->id)
            ->where('status', 'Pending')
            ->first();
    }

    /** Lý do khách KHÔNG được gửi yêu cầu lúc này (null = được gửi). */
    public function blockReason(Customer $customer): ?string
    {
        if (DB::table('invoices')->where('customer_id', $customer->id)->where('status', 'Unpaid')->exists()) {
            return 'You have an unpaid invoice. Please pay it before requesting a machine.';
        }
        if (DB::table('play_sessions')->where('customer_id', $customer->id)->where('status', 'Active')->exists()) {
            return 'You are already playing on a machine.';
        }
        if ($this->pendingFor($customer)) {
            return 'You already have a pending request.';
        }

        return null;
    }

    public function create(Customer $customer, Computer $computer, string $planType, ?string $checkinCode): PlayRequest
    {
        $this->expireOverdue();

        if (! $this->checkin->verify($checkinCode)) {
            throw ValidationException::withMessages(['checkin_code' => 'Wrong check-in code. Ask the counter staff for today\'s code.']);
        }
        if ($reason = $this->blockReason($customer)) {
            throw ValidationException::withMessages(['request' => $reason]);
        }

        // máy đang được giữ cho lượt đặt trước của khách khác (Câu 20b)
        app(ReservationService::class)->assertNotHeldForOthers($computer->id, $customer->id, 'request');

        $plan = $this->pricing->plansForType($computer->computer_type_id)->firstWhere('plan_type', $planType);
        if (! $plan || ! $plan->available) {
            throw ValidationException::withMessages(['plan_type' => 'This package cannot be started at this time.']);
        }

        try {
            return DB::transaction(function () use ($customer, $computer, $planType) {
                // Khóa dòng máy để hai khách bấm cùng lúc không cùng giữ được một máy
                $status = DB::table('computers')->where('id', $computer->id)->lockForUpdate()->value('status');
                if ($status !== 'Available' || ! $computer->is_active) {
                    throw ValidationException::withMessages(['request' => 'This machine is no longer available. Please pick another one.']);
                }

                $now = now();

                return PlayRequest::create([
                    'customer_id' => $customer->id,
                    'computer_id' => $computer->id,
                    'plan_type' => $planType,
                    'status' => 'Pending',
                    'requested_at' => $now,
                    'expires_at' => $now->copy()->addMinutes($this->holdMinutes()),
                ]);
            });
        } catch (QueryException $e) {
            // Ràng buộc trong database chặn lại (ví dụ ai đó vừa giữ máy này trước một tích tắc)
            report($e);
            throw ValidationException::withMessages(['request' => 'This machine is no longer available. Please pick another one.']);
        }
    }

    /** Khách tự hủy, chỉ khi yêu cầu còn Pending. */
    public function cancel(Customer $customer, int $requestId): bool
    {
        return DB::table('play_requests')
            ->where('id', $requestId)
            ->where('customer_id', $customer->id)
            ->where('status', 'Pending')
            ->update(['status' => 'Cancelled', 'handled_at' => now()]) === 1;
    }
}
