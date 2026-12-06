<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// Runs on cyberzone_test. DatabaseTransactions: every change is rolled back.
class HrTest extends TestCase
{
    use DatabaseTransactions;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->today = date('Y-m-d');
        DB::table('work_schedules')->delete(); // start each test from an empty schedule (rolled back)
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function at(string $dateTime): void
    {
        Carbon::setTestNow(Carbon::parse($dateTime));
    }

    private function login(string $email): void
    {
        $this->post('/logout');
        $this->post('/login', ['email' => $email, 'password' => 'Cyber@123'])->assertRedirect();
    }

    private function schedule(int $employeeId, string $shiftCode, string $date): void
    {
        DB::table('work_schedules')->insert(['employee_id' => $employeeId, 'shift_id' => DB::table('shifts')->where('code', $shiftCode)->value('id'),
            'work_date' => $date, 'assigned_by' => 2, 'status' => 'Scheduled', 'created_at' => now()]);
    }

    private function payroll(int $employeeId): object
    {
        return DB::table('payrolls')->where('employee_id', $employeeId)->where('pay_year', 2026)->where('pay_month', 10)->first();
    }

    public function test_october_payroll(): void
    {
        $this->login('manager@cyberzone.test');
        $this->post('/admin/payroll/calculate', ['month' => '2026-10'])->assertSessionHas('success');
        // staff day shifts: 160h x 25,000 + 200,000 ; staff 4 night: 160h x 30,000 + 200,000 ; manager 12,000,000 + 500,000
        $this->assertSame([9600, 4000000, 200000, 4200000], [(int) $this->payroll(2)->total_minutes, (int) $this->payroll(2)->work_pay, (int) $this->payroll(2)->allowance, (int) $this->payroll(2)->net_pay]);
        $this->assertSame(5000000, (int) $this->payroll(4)->net_pay);
        $this->assertSame(['Monthly', 12500000], [$this->payroll(1)->pay_type, (int) $this->payroll(1)->net_pay]);
        $this->assertSame(6, DB::table('payrolls')->where('pay_month', 10)->count());
        $this->get('/admin/payroll?month=2026-10')->assertOk()->assertSee('4,200,000')->assertSee('12,500,000');

        $p = $this->payroll(2);
        $this->post("/admin/payroll/{$p->id}/adjust", ['adj_type' => 'Bonus', 'amount' => 300000, 'reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post("/admin/payroll/{$p->id}/adjust", ['adj_type' => 'Bonus', 'amount' => 300000, 'reason' => 'Best staff of the month'])->assertSessionHasNoErrors();
        $this->post("/admin/payroll/{$p->id}/adjust", ['adj_type' => 'Deduction', 'amount' => 100000, 'reason' => 'Late three times'])->assertSessionHasNoErrors();
        $this->post("/admin/payroll/{$p->id}/adjust", ['adj_type' => 'Deduction', 'amount' => 9000000, 'reason' => 'Too much deduction'])->assertSessionHasErrors('amount');
        $this->assertSame([300000, 100000, 4400000], [(int) $this->payroll(2)->bonus, (int) $this->payroll(2)->deduction, (int) $this->payroll(2)->net_pay]);

        // recalculating keeps bonuses and deductions
        $this->post('/admin/payroll/calculate', ['month' => '2026-10']);
        $this->assertSame(4400000, (int) $this->payroll(2)->net_pay);

        // confirm -> locked (BR10)
        $this->post("/admin/payroll/{$p->id}/confirm")->assertSessionHasNoErrors();
        $this->assertSame('Confirmed', $this->payroll(2)->status);
        $this->post("/admin/payroll/{$p->id}/adjust", ['adj_type' => 'Bonus', 'amount' => 1, 'reason' => 'after confirm'])->assertSessionHasErrors('amount');
        $this->post("/admin/payroll/{$p->id}/confirm")->assertSessionHasErrors('payroll');
        $this->post('/admin/payroll/calculate', ['month' => '2026-10'])->assertSessionHas('success', fn ($m) => str_contains($m, '1 already confirmed'));
        $this->assertSame(4400000, (int) $this->payroll(2)->net_pay);
        // attendance of a confirmed month cannot change
        $att = DB::table('attendance')->where('employee_id', 2)->first();
        $this->post("/admin/attendance/{$att->id}/adjust", ['check_in' => '2026-10-01T06:00', 'check_out' => '2026-10-01T15:00', 'reason' => 'Stayed late'])->assertSessionHasErrors('attendance');
        // future month is rejected
        $this->post('/admin/payroll/calculate', ['month' => now()->addMonths(2)->format('Y-m')])->assertSessionHasErrors('month');
    }

    public function test_check_in_rules_day_shift(): void
    {
        $this->schedule(2, 'MORNING', $this->today);
        $this->login('staff1@cyberzone.test'); // employee 2

        $this->at("{$this->today} 05:20:00");
        $this->get('/admin/my-attendance')->assertSee('No shift to start now');
        $this->post('/admin/my-attendance/check-in')->assertSessionHasErrors('attendance');

        $this->at("{$this->today} 05:35:00");
        $this->get('/admin/my-attendance')->assertSee('Check in');
        $this->post('/admin/my-attendance/check-in')->assertSessionHasNoErrors();
        $this->post('/admin/my-attendance/check-in')->assertSessionHasErrors('attendance');
        $a = DB::table('attendance')->where('employee_id', 2)->where('status', 'Open')->first();
        $this->assertSame([25000, $this->today], [(int) $a->hourly_rate_applied, $a->work_date]);

        $this->at("{$this->today} 14:10:00");
        $this->post('/admin/my-attendance/check-out')->assertSessionHas('success', 'Checked out. Worked 8h 10m.');
        $a = DB::table('attendance')->where('id', $a->id)->first();
        $this->assertSame(['Closed', 490], [$a->status, (int) $a->worked_minutes]); // counted from 06:00, not 05:35
        // the same scheduled shift cannot be checked into twice
        $this->at("{$this->today} 10:00:00");
        $this->post('/admin/my-attendance/check-in')->assertSessionHasErrors('attendance');
    }

    public function test_night_shift_crosses_midnight_and_no_schedule(): void
    {
        $this->schedule(4, 'NIGHT', $this->today);
        $this->login('staff3@cyberzone.test'); // employee 4
        $tomorrow = Carbon::parse($this->today)->addDay()->toDateString();

        $this->at("{$tomorrow} 01:00:00"); // late, but still inside the night shift of today
        $this->post('/admin/my-attendance/check-in')->assertSessionHasNoErrors();
        $this->at("{$tomorrow} 06:00:00");
        $this->post('/admin/my-attendance/check-out');
        $a = DB::table('attendance')->where('employee_id', 4)->orderByDesc('id')->first();
        $this->assertSame([$this->today, 300, 30000], [$a->work_date, (int) $a->worked_minutes, (int) $a->hourly_rate_applied]);

        $this->login('staff2@cyberzone.test'); // employee 3, no schedule
        $this->at("{$this->today} 15:00:00");
        $this->post('/admin/my-attendance/check-in')->assertSessionHasErrors('attendance');
    }

    public function test_schedule_page_and_manual_attendance(): void
    {
        $this->login('manager@cyberzone.test');
        $shift = DB::table('shifts')->where('code', 'AFTERNOON')->value('id');
        $this->post('/admin/schedules', ['employee_id' => 3, 'shift_id' => $shift, 'work_date' => Carbon::parse($this->today)->subDay()->toDateString()])->assertSessionHasErrors('work_date');
        $this->post('/admin/schedules', ['employee_id' => 3, 'shift_id' => $shift, 'work_date' => $this->today])->assertSessionHasNoErrors();
        $this->post('/admin/schedules', ['employee_id' => 3, 'shift_id' => $shift, 'work_date' => $this->today])->assertSessionHasErrors('shift_id');
        $this->get('/admin/schedules')->assertOk()->assertSee('Afternoon shift');
        $sid = DB::table('work_schedules')->where('employee_id', 3)->value('id');
        $this->post("/admin/schedules/{$sid}/cancel")->assertSessionHas('success');
        $this->post('/admin/schedules', ['employee_id' => 3, 'shift_id' => $shift, 'work_date' => $this->today])->assertSessionHasNoErrors(); // re-assign
        $this->assertSame('Scheduled', DB::table('work_schedules')->where('id', $sid)->value('status'));

        // manual record with reason (no schedule)
        $d = Carbon::parse($this->today)->subDays(2)->toDateString();
        $this->post('/admin/attendance/manual', ['employee_id' => 5, 'shift_id' => $shift, 'work_date' => $d, 'check_in' => "{$d}T14:00", 'check_out' => "{$d}T21:30", 'reason' => ''])->assertSessionHasErrors('reason');
        $this->post('/admin/attendance/manual', ['employee_id' => 5, 'shift_id' => $shift, 'work_date' => $d, 'check_in' => "{$d}T14:00", 'check_out' => "{$d}T21:30", 'reason' => 'Forgot to check in'])->assertSessionHasNoErrors();
        $a = DB::table('attendance')->where('employee_id', 5)->where('work_date', $d)->first();
        $this->assertSame(['Adjusted', 450, 2], [$a->status, (int) $a->worked_minutes, (int) $a->adjusted_by]);
        $this->post('/admin/attendance/manual', ['employee_id' => 5, 'shift_id' => $shift, 'work_date' => $d, 'check_in' => "{$d}T14:00", 'check_out' => "{$d}T15:00", 'reason' => 'Duplicate test'])->assertSessionHasErrors('attendance');
        $this->post("/admin/attendance/{$a->id}/adjust", ['check_in' => "{$d}T14:00", 'check_out' => "{$d}T13:00", 'reason' => 'Wrong order'])->assertSessionHasErrors('check_out');

        // shift rate change applies to new check-ins only
        $this->post("/admin/shifts/{$shift}", ['hourly_rate' => 26000, 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(25000, (int) DB::table('attendance')->where('id', $a->id)->value('hourly_rate_applied'));
    }

    public function test_permissions(): void
    {
        $this->login('staff1@cyberzone.test');
        $this->get('/admin/my-attendance')->assertOk();
        foreach (['/admin/payroll', '/admin/schedules', '/admin/attendance'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->login('admin@cyberzone.test');
        $this->get('/admin/my-attendance')->assertForbidden();
        $this->get('/admin/payroll')->assertForbidden();
    }
}
