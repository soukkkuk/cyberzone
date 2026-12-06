<?php

use App\Services\LoyaltyService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

// Runs on cyberzone_test. DatabaseTransactions: every change is rolled back.
class ReportsLoyaltyTest extends TestCase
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

    private function points(int $customerId): int
    {
        return (int) DB::table('customers')->where('id', $customerId)->value('points');
    }

    /** open + end a session, return invoice */
    private function play(string $pc, array $who, int $minutes, string $plan = 'Hourly', ?string $prepay = null): object
    {
        $this->login('staff1@cyberzone.test');
        $this->post('/admin/sessions', ['computer' => $pc, 'plan_type' => $plan, 'prepay_method' => $prepay] + $who)->assertSessionHasNoErrors();
        $s = DB::table('play_sessions')->orderByDesc('id')->first();
        Carbon::setTestNow(now()->addMinutes($minutes));
        $this->post("/admin/sessions/{$s->id}/end")->assertSessionHasNoErrors();

        return DB::table('invoices')->where('session_id', $s->id)->first();
    }

    public function test_points_on_every_path_to_paid(): void
    {
        // 1) cash payment at the counter: 61 min = 25,000 -> 2 points
        $inv = $this->play('PC01', ['member' => 'CUS0001'], 61);
        $this->assertSame(0, $this->points(1)); // not paid yet
        $this->post("/admin/invoices/{$inv->id}/pay", ['method' => 'Cash', 'amount' => 10000, 'idempotency_key' => (string) Str::uuid()]);
        $this->assertSame(0, $this->points(1)); // partial
        $this->post("/admin/invoices/{$inv->id}/pay", ['method' => 'Cash', 'amount' => 15000, 'idempotency_key' => (string) Str::uuid()]);
        $this->assertSame(2, $this->points(1));
        $this->assertSame(0, app(LoyaltyService::class)->awardForInvoice($inv->id)); // never twice
        $this->assertSame(1, DB::table('point_transactions')->where('invoice_id', $inv->id)->count());

        // 2) combo fully prepaid, invoice becomes Paid when the session ends: 40,000 -> 4 points
        Carbon::setTestNow(Carbon::parse(date('Y-m-d').' 10:00:00'));
        $this->play('PC02', ['member' => 'CUS0004'], 120, 'MorningCombo', 'Cash');
        $this->assertSame(4, $this->points(4));

        // 3) take-away paid by wallet: Red Bull 20,000 -> 2 points
        $this->login('staff1@cyberzone.test');
        $this->post('/admin/orders', ['target' => 'takeaway', 'qty' => [DB::table('products')->where('sku', 'DR004')->value('id') => 1], 'member' => 'CUS0006', 'method' => 'Wallet', 'pin' => '123456'])->assertSessionHasNoErrors();
        $this->assertSame(2, $this->points(6));

        // walk-in guests get nothing
        Carbon::setTestNow(Carbon::parse(date('Y-m-d').' 10:00:00'));
        $g = $this->play('PC03', ['guest_name' => 'G'], 120);
        $this->post("/admin/invoices/{$g->id}/pay", ['method' => 'Cash', 'amount' => (int) $g->total_amount, 'idempotency_key' => (string) Str::uuid()]);
        $this->assertSame(0, DB::table('point_transactions')->where('invoice_id', $g->id)->count());

        // the member sees the points on the website
        $this->login('customer1@cyberzone.test');
        $this->get('/my/wallet')->assertSee('Loyalty points')->assertSee('Points history')->assertSee($inv->invoice_code);
    }

    public function test_report_access(): void
    {
        $this->login('staff1@cyberzone.test');
        $this->get('/admin/reports')->assertForbidden();
        $this->get('/admin')->assertSee('Active sessions')->assertDontSee('Revenue today');

        DB::table('user_permissions')->insert(['user_id' => 3, 'permission_id' => DB::table('permissions')->where('code', 'report.sessions')->value('id'), 'granted_by' => 2]);
        $this->login('staff1@cyberzone.test');
        $this->get('/admin/reports')->assertOk()->assertSee('Play sessions')->assertDontSee('Revenue &amp; sales', false);
        $this->get('/admin/reports?tab=revenue')->assertOk()->assertSee('Machine utilisation'); // falls back to an allowed tab

        $this->login('admin@cyberzone.test');
        $this->get('/admin/reports')->assertForbidden();
        $this->get('/admin')->assertDontSee('Active sessions')->assertDontSee('Revenue today');
    }

    public function test_revenue_and_dashboard_numbers(): void
    {
        $inv = $this->play('PC04', ['guest_name' => 'G'], 61); // 25,000
        $this->post("/admin/invoices/{$inv->id}/pay", ['method' => 'Cash', 'amount' => 25000, 'idempotency_key' => (string) Str::uuid()]);
        $this->play('PC05', ['guest_name' => 'H'], 30); // 10,000 left unpaid
        // online top-up (advance, not revenue)
        $this->login('customer2@cyberzone.test');
        $this->post('/my/wallet/topup', ['amount' => 100000]);
        $this->post('/my/wallet/gateway/'.session('pending_topup')['ref'].'/pay');

        $this->login('manager@cyberzone.test');
        $this->get('/admin')->assertSee('Revenue today')->assertSee('25,000')->assertSee('Unpaid invoices')->assertSee('1 · 10,000');
        $res = $this->get('/admin/reports?tab=revenue');
        $res->assertOk()->assertSee('Money received vs revenue')->assertSee('100,000')->assertSee('Walk-in guest');
        $this->get('/admin/reports?tab=sessions')->assertOk()->assertSee('Machine utilisation');
        $this->get('/admin/reports?tab=inventory')->assertOk()->assertSee('Stock value');
        $this->get('/admin/reports?tab=sop')->assertOk()->assertSee('Last 4 weeks')->assertSee('Next week');
        $this->get('/admin/reports?tab=payroll&year=2026')->assertOk();
    }
}
