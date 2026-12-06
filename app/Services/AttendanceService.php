<?php

namespace App\Services;

use App\Support\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Chấm công (Câu 16b):
 *  - Staff chỉ check-in khi có LỊCH ca đó (work_schedules Scheduled), sớm tối đa 30 phút, trước khi ca kết thúc.
 *    Ca đêm 22:00-06:00 thuộc ngày bắt đầu ca (work_date).
 *  - Phút công tính từ MAX(giờ check-in, giờ bắt đầu ca) đến giờ check-out:
 *    đến sớm để chuẩn bị không được tính thêm, về muộn được tính theo thực tế.
 *  - Lương giờ "chụp" từ ca lúc check-in (hourly_rate_applied).
 *  - Không có lịch: Manager ghi công tay, bắt buộc lý do (status Adjusted).
 *  - Tháng đã chốt lương thì không sửa chấm công của tháng đó.
 */
class AttendanceService
{
    public const EARLY_MINUTES = 30;

    /** Giờ bắt đầu / kết thúc thật của một ca vào một ngày. @return array{0: Carbon, 1: Carbon} */
    public function shiftWindow(object $shift, string $workDate): array
    {
        $start = Carbon::parse($workDate.' '.$shift->start_time);
        $end = Carbon::parse($workDate.' '.$shift->end_time);
        if ($shift->crosses_midnight || $end->lte($start)) {
            $end->addDay();
        }

        return [$start, $end];
    }

    /** Lịch có thể check-in ngay bây giờ (null nếu không có). */
    public function checkInnableSchedule(int $employeeId): ?object
    {
        $now = now();
        $rows = DB::table('work_schedules as w')->join('shifts as s', 's.id', '=', 'w.shift_id')
            ->where('w.employee_id', $employeeId)->where('w.status', 'Scheduled')
            ->whereIn('w.work_date', [$now->toDateString(), $now->copy()->subDay()->toDateString()])
            ->whereNotExists(fn ($q) => $q->from('attendance as a')->whereColumn('a.schedule_id', 'w.id'))
            ->get(['w.id', 'w.work_date', 'w.shift_id', 's.name', 's.start_time', 's.end_time', 's.crosses_midnight', 's.hourly_rate']);

        foreach ($rows as $row) {
            [$start, $end] = $this->shiftWindow($row, $row->work_date);
            if ($now->gte($start->copy()->subMinutes(self::EARLY_MINUTES)) && $now->lt($end)) {
                $row->start = $start;
                $row->end = $end;

                return $row;
            }
        }

        return null;
    }

    public function checkIn(int $employeeId): void
    {
        if (DB::table('attendance')->where('employee_id', $employeeId)->where('status', 'Open')->exists()) {
            throw ValidationException::withMessages(['attendance' => 'You are already checked in.']);
        }
        $schedule = $this->checkInnableSchedule($employeeId)
            ?? throw ValidationException::withMessages(['attendance' => 'You have no scheduled shift to start now (you can check in up to '.self::EARLY_MINUTES.' minutes early).']);

        DB::table('attendance')->insert([
            'schedule_id' => $schedule->id,
            'employee_id' => $employeeId,
            'shift_id' => $schedule->shift_id,
            'work_date' => $schedule->work_date,
            'check_in' => now(),
            'hourly_rate_applied' => $schedule->hourly_rate,
            'status' => 'Open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function checkOut(int $employeeId): int
    {
        return DB::transaction(function () use ($employeeId) {
            $row = DB::table('attendance as a')->join('shifts as s', 's.id', '=', 'a.shift_id')
                ->where('a.employee_id', $employeeId)->where('a.status', 'Open')->lockForUpdate()
                ->first(['a.*', 's.start_time', 's.end_time', 's.crosses_midnight']);
            if (! $row) {
                throw ValidationException::withMessages(['attendance' => 'You are not checked in.']);
            }

            $in = Carbon::parse($row->check_in);
            $out = now()->max($in->copy()->addSecond()); // CHECK: check_out > check_in
            [$start] = $this->shiftWindow($row, $row->work_date);
            $minutes = (int) max(0, floor($in->max($start)->diffInSeconds($out, false) / 60));

            DB::table('attendance')->where('id', $row->id)->update([
                'check_out' => $out, 'worked_minutes' => $minutes, 'status' => 'Closed', 'updated_at' => now(),
            ]);

            return $minutes;
        });
    }

    /** Manager ghi công tay (không có lịch / quên chấm). */
    public function addManual(int $employeeId, int $shiftId, string $workDate, string $in, string $out, string $reason, int $byUserId): void
    {
        $this->assertMonthOpen($employeeId, $workDate);
        [$checkIn, $checkOut] = $this->times($in, $out);
        if (DB::table('attendance')->where('employee_id', $employeeId)->where('work_date', $workDate)->where('shift_id', $shiftId)->exists()) {
            throw ValidationException::withMessages(['attendance' => 'This employee already has a record for that shift and day. Adjust it instead.']);
        }
        $rate = DB::table('shifts')->where('id', $shiftId)->value('hourly_rate');

        $id = DB::table('attendance')->insertGetId([
            'employee_id' => $employeeId, 'shift_id' => $shiftId, 'work_date' => $workDate,
            'check_in' => $checkIn, 'check_out' => $checkOut,
            'worked_minutes' => intdiv((int) $checkIn->diffInSeconds($checkOut), 60),
            'hourly_rate_applied' => $rate, 'status' => 'Adjusted', 'adjusted_by' => $byUserId, 'adjust_reason' => $reason,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Audit::log('attendance.manual', 'attendance', $id, $reason);
    }

    /** Manager sửa giờ vào / ra (bắt buộc lý do). */
    public function adjust(int $attendanceId, string $in, string $out, string $reason, int $byUserId): void
    {
        $row = DB::table('attendance')->find($attendanceId) ?? abort(404);
        $this->assertMonthOpen($row->employee_id, $row->work_date);
        [$checkIn, $checkOut] = $this->times($in, $out);

        DB::table('attendance')->where('id', $attendanceId)->update([
            'check_in' => $checkIn, 'check_out' => $checkOut,
            'worked_minutes' => intdiv((int) $checkIn->diffInSeconds($checkOut), 60),
            'status' => 'Adjusted', 'adjusted_by' => $byUserId, 'adjust_reason' => $reason, 'updated_at' => now(),
        ]);
        Audit::log('attendance.adjust', 'attendance', $attendanceId, $reason);
    }

    private function times(string $in, string $out): array
    {
        $checkIn = Carbon::parse($in);
        $checkOut = Carbon::parse($out);
        if ($checkOut->lte($checkIn) || $checkIn->diffInHours($checkOut) > 16) {
            throw ValidationException::withMessages(['check_out' => 'Check-out must be after check-in (at most 16 hours).']);
        }

        return [$checkIn, $checkOut];
    }

    private function assertMonthOpen(int $employeeId, string $workDate): void
    {
        $d = Carbon::parse($workDate);
        if (DB::table('payrolls')->where('employee_id', $employeeId)->where('pay_year', $d->year)->where('pay_month', $d->month)->where('status', 'Confirmed')->exists()) {
            throw ValidationException::withMessages(['attendance' => 'The payroll of '.$d->format('m/Y').' is confirmed; its attendance can no longer change.']);
        }
    }
}
