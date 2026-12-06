<?php

namespace App\Services;

use App\Support\Audit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bảng lương tháng (BR10: đã Confirmed thì khóa - trigger).
 *  Staff  (Hourly):  work_pay = Σ ROUND(phút công × lương giờ đã chụp / 60)  (bản ghi Closed / Adjusted trong tháng)
 *  Manager(Monthly): work_pay = monthly_salary của hợp đồng
 *  allowance = phụ cấp tháng của hợp đồng ; bonus / deduction = tổng các điều chỉnh (có lý do) do Manager nhập
 *  net_pay   = work_pay + allowance + bonus − deduction   (database CHECK lại công thức và net ≥ 0)
 */
class PayrollService
{
    /** Tính (hoặc tính lại) bảng lương Draft cho mọi nhân viên có hợp đồng Active. Bỏ qua bảng đã Confirmed. */
    public function calculate(int $year, int $month): array
    {
        $created = 0;
        $skipped = 0;
        $employees = DB::table('employees as e')->join('contracts as c', function ($j) {
            $j->on('c.employee_id', '=', 'e.id')->where('c.status', 'Active');
        })->where('e.status', '<>', 'Resigned')
            ->get(['e.id', 'c.pay_type', 'c.monthly_salary', 'c.monthly_allowance']);

        foreach ($employees as $e) {
            $existing = DB::table('payrolls')->where('employee_id', $e->id)->where('pay_year', $year)->where('pay_month', $month)->first();
            if ($existing && $existing->status === 'Confirmed') {
                $skipped++;
                continue;
            }

            $att = DB::table('attendance')->where('employee_id', $e->id)->whereIn('status', ['Closed', 'Adjusted'])
                ->whereYear('work_date', $year)->whereMonth('work_date', $month)
                ->selectRaw('COALESCE(SUM(worked_minutes),0) AS minutes, COALESCE(SUM(ROUND(worked_minutes * hourly_rate_applied / 60)),0) AS pay')
                ->first();

            $workPay = $e->pay_type === 'Monthly' ? (int) $e->monthly_salary : (int) $att->pay;
            $values = [
                'pay_type' => $e->pay_type,
                'total_minutes' => (int) $att->minutes,
                'work_pay' => $workPay,
                'allowance' => (int) $e->monthly_allowance,
            ];

            if ($existing) {
                $this->save($existing->id, $values);
            } else {
                DB::table('payrolls')->insert($values + [
                    'employee_id' => $e->id, 'pay_year' => $year, 'pay_month' => $month,
                    'bonus' => 0, 'deduction' => 0, 'net_pay' => $workPay + (int) $e->monthly_allowance,
                    'status' => 'Draft', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $created++;
        }
        Audit::log('payroll.calculate', 'payroll', null, sprintf('%02d/%d: %d calculated, %d confirmed skipped', $month, $year, $created, $skipped));

        return ['calculated' => $created, 'skipped' => $skipped];
    }

    public function addAdjustment(int $payrollId, string $type, int $amount, string $reason, int $byUserId): void
    {
        DB::transaction(function () use ($payrollId, $type, $amount, $reason, $byUserId) {
            $p = DB::table('payrolls')->where('id', $payrollId)->lockForUpdate()->first() ?? abort(404);
            if ($p->status !== 'Draft') {
                throw ValidationException::withMessages(['amount' => 'This payroll is confirmed and locked.']);
            }
            DB::table('payroll_adjustments')->insert([
                'payroll_id' => $payrollId, 'adj_type' => $type, 'amount' => $amount, 'reason' => $reason,
                'created_by' => $byUserId, 'created_at' => now(),
            ]);
            $this->save($payrollId, []);
        });
    }

    public function confirm(int $payrollId, int $byUserId): void
    {
        $ok = DB::table('payrolls')->where('id', $payrollId)->where('status', 'Draft')
            ->update(['status' => 'Confirmed', 'confirmed_by' => $byUserId, 'confirmed_at' => now(), 'updated_at' => now()]);
        if (! $ok) {
            throw ValidationException::withMessages(['payroll' => 'This payroll is already confirmed.']);
        }
        Audit::log('payroll.confirm', 'payroll', $payrollId);
    }

    /** Ghi lại bảng lương: thưởng / khấu trừ lấy từ payroll_adjustments, net tính lại. */
    private function save(int $payrollId, array $values): void
    {
        $p = DB::table('payrolls')->find($payrollId);
        $adj = DB::table('payroll_adjustments')->where('payroll_id', $payrollId)
            ->selectRaw("COALESCE(SUM(CASE WHEN adj_type = 'Bonus' THEN amount END),0) AS bonus, COALESCE(SUM(CASE WHEN adj_type = 'Deduction' THEN amount END),0) AS deduction")
            ->first();

        $workPay = $values['work_pay'] ?? (int) $p->work_pay;
        $allowance = $values['allowance'] ?? (int) $p->allowance;
        $net = $workPay + $allowance + (int) $adj->bonus - (int) $adj->deduction;
        if ($net < 0) {
            throw ValidationException::withMessages(['amount' => 'Deductions cannot be larger than the pay (net would be '.number_format($net).').']);
        }

        try {
            DB::table('payrolls')->where('id', $payrollId)->update($values + [
                'bonus' => (int) $adj->bonus, 'deduction' => (int) $adj->deduction, 'net_pay' => $net, 'updated_at' => now(),
            ]);
        } catch (QueryException $e) {
            throw ValidationException::withMessages(['amount' => \App\Support\Code::dbMessage($e) ?? 'The payroll could not be saved.']);
        }
    }
}
