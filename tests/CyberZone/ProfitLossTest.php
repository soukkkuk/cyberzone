<?php

use App\Services\ReportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

// Runs on cyberzone_test. DatabaseTransactions: every change is rolled back.
class ProfitLossTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse(date('Y-m-d').' 10:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function login(string $email): void
    {
        $this->post('/logout');
        $this->post('/login', ['email' => $email, 'password' => 'Cyber@123'])->assertRedirect();
    }

    private function pid(string $sku): int
    {
        return (int) DB::table('products')->where('sku', $sku)->value('id');
    }

    private function month(): object
    {
        return app(ReportService::class)->profitAndLoss((int) date('Y'))['rows']->firstWhere('month', (int) date('n'));
    }

    public function test_profit_and_loss_numbers(): void
    {
        $this->login('staff1@cyberzone.test');
        // take-away: 2 Red Bull (price 20,000, cost 12,000) and 1 Gamer Combo (35,000; cost 9,000 + 3,500 + 8,000 = 20,500)
        $this->post('/admin/orders', ['target' => 'takeaway', 'qty' => [$this->pid('DR004') => 2], 'method' => 'Cash'])->assertSessionHasNoErrors();
        $this->post('/admin/orders', ['target' => 'takeaway', 'qty' => [$this->pid('CB001') => 1], 'method' => 'Cash'])->assertSessionHasNoErrors();
        // a paid hourly session: 61 min A&R = 25,000 (no cost of goods)
        $this->post('/admin/sessions', ['computer' => 'PC01', 'plan_type' => 'Hourly', 'guest_name' => 'G']);
        $s = DB::table('play_sessions')->orderByDesc('id')->first();
        Carbon::setTestNow(now()->addMinutes(61));
        $this->post("/admin/sessions/{$s->id}/end");
        $inv = DB::table('invoices')->where('session_id', $s->id)->first();
        $this->post("/admin/invoices/{$inv->id}/pay", ['method' => 'Cash', 'amount' => 25000, 'idempotency_key' => (string) Str::uuid()]);
        // an unpaid invoice is not revenue yet
        $this->post('/admin/sessions', ['computer' => 'PC02', 'plan_type' => 'Hourly', 'guest_name' => 'H']);
        $s2 = DB::table('play_sessions')->orderByDesc('id')->first();
        $this->post("/admin/sessions/{$s2->id}/end");

        // a damaged Coca-Cola (cost 8,000)
        $this->login('manager@cyberzone.test');
        $this->post('/admin/stock/issue', ['reason' => 'Damaged', 'qty' => [$this->pid('DR001') => 1]])->assertSessionHasNoErrors();

        $m = $this->month();
        $this->assertSame([100000, 44500, 55500, 8000, 0, 'none', 47500], [$m->revenue, $m->cogs, $m->gross, $m->losses, $m->payroll, $m->payroll_status, $m->net]);
        $this->assertSame(55.5, $m->gross_margin);
        $this->assertSame(47.5, $m->net_margin);

        $this->get('/admin/reports?tab=profit')->assertOk()
            ->assertSee('Profit &amp; loss by month', false)->assertSee('100,000')->assertSee('−44,500')->assertSee('47,500')
            ->assertSee('not calculated')->assertSee('How it is calculated');
    }

    public function test_payroll_month_and_loss(): void
    {
        $this->login('manager@cyberzone.test');
        $this->post('/admin/payroll/calculate', ['month' => '2026-10'])->assertSessionHas('success');
        $oct = app(ReportService::class)->profitAndLoss(2026)['rows']->firstWhere('month', 10);
        // 4 day-shift staff x 4,200,000 + 1 night staff 5,000,000 + manager 12,500,000
        $this->assertSame([0, 34300000, 'draft', -34300000], [$oct->revenue, $oct->payroll, $oct->payroll_status, $oct->net]);
        $this->assertNull($oct->net_margin);
        $this->get('/admin/reports?tab=profit&year=2026')->assertSee('Oct 2026')->assertSee('−34,300,000')->assertSee('draft');

        DB::table('payrolls')->where('pay_year', 2026)->where('pay_month', 10)
            ->update(['status' => 'Confirmed', 'confirmed_by' => 2, 'confirmed_at' => now()]);
        $this->assertSame('confirmed', app(ReportService::class)->profitAndLoss(2026)['rows']->firstWhere('month', 10)->payroll_status);
    }

    public function test_access(): void
    {
        $this->login('staff1@cyberzone.test');
        $this->get('/admin/reports?tab=profit')->assertForbidden();
        $this->login('admin@cyberzone.test');
        $this->get('/admin/reports?tab=profit')->assertForbidden();
        $this->login('manager@cyberzone.test');
        $this->get('/admin/reports')->assertSee('Profit &amp; loss', false);
    }
}
