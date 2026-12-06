<?php

namespace App\Services;

use App\Models\Customer;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Đặt trước máy (ưu tiên 3, Câu 20 = A, A, A):
 *  - Đặt trước tối đa 3 ngày, sớm nhất 1 giờ trước giờ chơi, dài 1-5 tiếng, mỗi khách tối đa 1 lượt Booked.
 *  - Từ 30 phút trước giờ đặt đến 15 phút sau giờ đặt, máy được GIỮ: không mở phiên / không nhận yêu cầu cho người khác.
 *  - Trễ quá 15 phút: lượt đặt thành NoShow, máy được thả.
 *  - Không cọc. 2 lần NoShow trong 30 ngày: không được đặt trước trong 7 ngày kể từ lần NoShow gần nhất.
 *  - Khách hủy được trước giờ đặt. Nhân viên bắt đầu phiên từ lượt đặt -> Used.
 * Bảng reservations không đổi trạng thái máy (Reserved chỉ dùng cho yêu cầu 10 phút).
 */
class ReservationService
{
    public const MAX_DAYS_AHEAD = 3;
    public const MIN_LEAD_MINUTES = 60;
    public const MIN_HOURS = 1;
    public const MAX_HOURS = 5;
    public const HOLD_BEFORE_MINUTES = 30;
    public const GRACE_MINUTES = 15;
    public const NOSHOW_LIMIT = 2;
    public const NOSHOW_WINDOW_DAYS = 30;
    public const BLOCK_DAYS = 7;

    /** Lượt đặt trễ quá 15 phút -> NoShow. Gọi mỗi khi xem / dùng lịch đặt. */
    public function expireNoShows(): int
    {
        return DB::table('reservations')->where('status', 'Booked')
            ->where('reserved_from', '<', now()->subMinutes(self::GRACE_MINUTES))
            ->update(['status' => 'NoShow']);
    }

    /** Lượt đặt đang GIỮ máy lúc này (cửa sổ [from − 30', from + 15']). */
    public function holding(int $computerId): ?object
    {
        $this->expireNoShows();

        return DB::table('reservations as r')->join('customers as c', 'c.id', '=', 'r.customer_id')
            ->where('r.computer_id', $computerId)->where('r.status', 'Booked')
            ->where('r.reserved_from', '<=', now()->addMinutes(self::HOLD_BEFORE_MINUTES))
            ->where('r.reserved_from', '>=', now()->subMinutes(self::GRACE_MINUTES))
            ->first(['r.*', 'c.full_name', 'c.customer_code']);
    }

    /** Ném lỗi nếu máy đang được giữ cho một khách KHÁC. */
    public function assertNotHeldForOthers(int $computerId, ?int $customerId, string $field = 'computer'): void
    {
        $r = $this->holding($computerId);
        if ($r && (int) $r->customer_id !== (int) $customerId) {
            throw ValidationException::withMessages([$field => 'This machine is booked from '.substr($r->reserved_from, 11, 5).' by another member.']);
        }
    }

    /** Lượt đặt sắp tới (Booked) theo máy: [computer_id => giờ bắt đầu gần nhất]. */
    public function nextBookings(): Collection
    {
        $this->expireNoShows();

        return DB::table('reservations')->where('status', 'Booked')
            ->where('reserved_from', '<', now()->addDay())
            ->groupBy('computer_id')
            ->selectRaw('computer_id, MIN(reserved_from) AS next_from')
            ->pluck('next_from', 'computer_id');
    }

    /** Lý do khách KHÔNG được đặt lúc này (null = được). */
    public function blockReason(Customer $customer): ?string
    {
        $this->expireNoShows();
        if (DB::table('reservations')->where('customer_id', $customer->id)->where('status', 'Booked')->exists()) {
            return 'You already have a booking. Cancel it or use it first.';
        }
        if (DB::table('invoices')->where('customer_id', $customer->id)->where('status', 'Unpaid')->exists()) {
            return 'You have an unpaid invoice. Please pay it before booking.';
        }
        $noShows = DB::table('reservations')->where('customer_id', $customer->id)->where('status', 'NoShow')
            ->where('reserved_from', '>=', now()->subDays(self::NOSHOW_WINDOW_DAYS))->orderByDesc('reserved_from')->pluck('reserved_from');
        if ($noShows->count() >= self::NOSHOW_LIMIT) {
            $until = Carbon::parse($noShows->first())->addDays(self::BLOCK_DAYS);
            if (now()->lt($until)) {
                return 'You missed '.$noShows->count().' bookings in the last '.self::NOSHOW_WINDOW_DAYS.' days. You can book again from '.$until->format('d/m H:i').'.';
            }
        }

        return null;
    }

    public function create(Customer $customer, int $computerId, CarbonInterface $from, int $hours): int
    {
        if ($reason = $this->blockReason($customer)) {
            throw ValidationException::withMessages(['reservation' => $reason]);
        }
        if ($hours < self::MIN_HOURS || $hours > self::MAX_HOURS) {
            throw ValidationException::withMessages(['hours' => 'A booking lasts '.self::MIN_HOURS.' to '.self::MAX_HOURS.' hours.']);
        }
        if ($from->lt(now()->addMinutes(self::MIN_LEAD_MINUTES))) {
            throw ValidationException::withMessages(['reserved_from' => 'Book at least '.self::MIN_LEAD_MINUTES.' minutes ahead. For now, use "Request" on the Machines page.']);
        }
        if ($from->gt(now()->addDays(self::MAX_DAYS_AHEAD))) {
            throw ValidationException::withMessages(['reserved_from' => 'You can book at most '.self::MAX_DAYS_AHEAD.' days ahead.']);
        }
        if ($from->minute % 15 !== 0 || $from->second !== 0) {
            throw ValidationException::withMessages(['reserved_from' => 'Choose a start time on :00, :15, :30 or :45.']);
        }
        $to = $from->copy()->addHours($hours);

        return DB::transaction(function () use ($customer, $computerId, $from, $to) {
            $pc = DB::table('computers')->where('id', $computerId)->where('is_active', 1)->lockForUpdate()->first();
            if (! $pc) {
                throw ValidationException::withMessages(['computer_id' => 'Machine not found.']);
            }
            // không trùng với lượt đặt khác của máy này (tính cả 30 phút giữ máy phía trước)
            $clash = DB::table('reservations')->where('computer_id', $computerId)->where('status', 'Booked')
                ->where('reserved_from', '<', $to->copy()->addMinutes(self::HOLD_BEFORE_MINUTES))
                ->where('reserved_to', '>', $from->copy()->subMinutes(self::HOLD_BEFORE_MINUTES))
                ->exists();
            if ($clash) {
                throw ValidationException::withMessages(['reserved_from' => $pc->code.' is already booked around that time. Choose another time or machine.']);
            }

            return DB::table('reservations')->insertGetId([
                'customer_id' => $customer->id, 'computer_id' => $computerId,
                'reserved_from' => $from, 'reserved_to' => $to, 'status' => 'Booked', 'created_at' => now(),
            ]);
        });
    }

    public function cancel(int $reservationId, ?int $customerId = null): bool
    {
        $q = DB::table('reservations')->where('id', $reservationId)->where('status', 'Booked');
        if ($customerId !== null) {
            $q->where('customer_id', $customerId)->where('reserved_from', '>', now());
        }

        return $q->update(['status' => 'Cancelled']) === 1;
    }

    /** Lượt đặt có thể bắt đầu phiên ngay bây giờ (trong cửa sổ giữ máy). */
    public function startable(int $reservationId): object
    {
        $this->expireNoShows();
        $r = DB::table('reservations')->find($reservationId);
        if (! $r || $r->status !== 'Booked') {
            throw ValidationException::withMessages(['session' => 'This booking is no longer active.']);
        }
        $from = Carbon::parse($r->reserved_from);
        if (now()->lt($from->copy()->subMinutes(self::HOLD_BEFORE_MINUTES))) {
            throw ValidationException::withMessages(['session' => 'Too early: this booking can start from '.$from->copy()->subMinutes(self::HOLD_BEFORE_MINUTES)->format('H:i').'.']);
        }

        return $r;
    }
}
