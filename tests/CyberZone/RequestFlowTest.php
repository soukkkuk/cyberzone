<?php

use App\Services\CheckinCodeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// DatabaseTransactions only: every change is rolled back.
class RequestFlowTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse(date('Y-m-d').' 16:00:00')); // 15:00-18:00: no combo can fit 3 hours
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function login(string $email): void
    {
        $this->post('/login', ['email' => $email, 'password' => 'Cyber@123'])->assertRedirect();
    }

    private function code(): string
    {
        return app(CheckinCodeService::class)->today();
    }

    private function pc(string $code): object
    {
        return DB::table('computers')->where('code', $code)->first();
    }

    private function send(string $pc, string $plan = 'Hourly', ?string $code = null)
    {
        return $this->post('/my/requests', ['computer' => $pc, 'plan_type' => $plan, 'checkin_code' => $code ?? $this->code()]);
    }

    public function test_code_is_six_digits_and_changes_daily(): void
    {
        $svc = app(CheckinCodeService::class);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $svc->today());
        $this->assertSame($svc->today(), $svc->forDate(now()));
        $this->assertNotSame($svc->today(), $svc->forDate(now()->addDay()));
    }

    public function test_guest_and_staff_cannot_request(): void
    {
        $this->get('/my/requests')->assertRedirect('/login');
        $this->get('/machines')->assertDontSee('/my/requests/new/', false);
        $this->login('staff1@cyberzone.test');
        $this->get('/my/requests')->assertForbidden();
        $this->send('PC05')->assertForbidden();
    }

    public function test_full_flow_request_then_cancel(): void
    {
        $this->login('customer1@cyberzone.test');
        $this->get('/machines')->assertSee('/my/requests/new/PC05', false);
        $this->get('/my/requests/new/PC05')->assertOk()->assertSee('Request PC05')->assertSee('not available now');

        // wrong code
        $this->send('PC05', 'Hourly', '000000')->assertSessionHasErrors('checkin_code');
        $this->assertSame('Available', $this->pc('PC05')->status);

        // combo outside its window
        $this->send('PC05', 'MorningCombo')->assertSessionHasErrors('plan_type');

        // correct
        $this->send('PC05')->assertSessionHasNoErrors()->assertRedirect('/my/requests');
        $this->assertSame('Reserved', $this->pc('PC05')->status);
        $req = DB::table('play_requests')->where('customer_id', 1)->where('status', 'Pending')->first();
        $this->assertSame(now()->addMinutes(10)->format('Y-m-d H:i:s'), $req->expires_at);

        $this->get('/my/requests')->assertSee('PC05 is held for you')->assertSee('Cancel request');
        $this->getJson('/api/machines')->assertJsonFragment(['code' => 'PC05', 'status' => 'Reserved', 'mine' => true]);
        $this->getJson('/api/my/request')->assertJson(['id' => $req->id, 'status' => 'Pending']);
        $this->get('/machines')->assertDontSee('/my/requests/new/', false); // no second request button

        // second request blocked
        $this->send('PC06')->assertSessionHasErrors('request');
        $this->assertSame('Available', $this->pc('PC06')->status);

        // cancel
        $this->post("/my/requests/{$req->id}/cancel")->assertRedirect('/my/requests');
        $this->assertSame('Cancelled', DB::table('play_requests')->where('id', $req->id)->value('status'));
        $this->assertSame('Available', $this->pc('PC05')->status);
        // cannot cancel twice
        $this->post("/my/requests/{$req->id}/cancel")->assertSessionHas('success', 'This request can no longer be cancelled.');
    }

    public function test_other_customer_cannot_take_or_cancel(): void
    {
        $this->login('customer1@cyberzone.test');
        $this->send('PC05');
        $id = DB::table('play_requests')->where('customer_id', 1)->value('id');
        $this->post('/logout');

        $this->login('customer2@cyberzone.test');
        $this->getJson('/api/machines')->assertJsonFragment(['code' => 'PC05', 'status' => 'Reserved', 'mine' => false]);
        $this->send('PC05')->assertSessionHasErrors('request');
        $this->post("/my/requests/{$id}/cancel");
        $this->assertSame('Pending', DB::table('play_requests')->where('id', $id)->value('status'));
    }

    public function test_expired_after_hold_time(): void
    {
        $this->login('customer2@cyberzone.test');
        $this->send('PC07')->assertSessionHasNoErrors();
        $this->assertSame('Reserved', $this->pc('PC07')->status);

        Carbon::setTestNow(now()->addMinutes(10)->addSecond());
        $this->getJson('/api/machines')->assertJsonFragment(['code' => 'PC07', 'status' => 'Available', 'mine' => false]);
        $this->assertSame('Expired', DB::table('play_requests')->where('customer_id', 2)->value('status'));
        $this->get('/my/requests')->assertSee('Expired')->assertSee('No pending request');
    }

    public function test_combo_window_including_overnight(): void
    {
        Carbon::setTestNow(Carbon::parse(date('Y-m-d').' 23:30:00'));
        $this->login('customer4@cyberzone.test');
        $this->send('PC22', 'MorningCombo')->assertSessionHasErrors('plan_type');
        $this->send('PC22', 'NightCombo')->assertSessionHasNoErrors();
        $this->assertSame('NightCombo', DB::table('play_requests')->where('customer_id', 4)->value('plan_type'));
    }

    public function test_combo_must_fit_three_hours(): void
    {
        $svc = app(\App\Services\PricingService::class);
        $avail = function (string $time) use ($svc) {
            return $svc->plansForType(1, Carbon::parse(date('Y-m-d').' '.$time))
                ->where('available', true)->pluck('plan_type')->sort()->values()->all();
        };
        $this->assertSame(['Hourly'], $avail('05:59'));
        $this->assertSame(['Hourly', 'MorningCombo'], $avail('06:00'));
        $this->assertSame(['Hourly', 'MorningCombo'], $avail('11:00'));
        $this->assertSame(['Hourly', 'MorningCombo'], $avail('15:00'));
        $this->assertSame(['Hourly'], $avail('15:01'));
        $this->assertSame(['Hourly'], $avail('17:59'));
        $this->assertSame(['Hourly', 'NightCombo'], $avail('18:00'));
        $this->assertSame(['Hourly', 'NightCombo'], $avail('23:59'));
        $this->assertSame(['Hourly', 'NightCombo'], $avail('00:30'));
        $this->assertSame(['Hourly', 'NightCombo'], $avail('03:00'));
        $this->assertSame(['Hourly'], $avail('03:01'));

        $prices = $svc->currentPlans()->mapWithKeys(fn ($p) => [$p->type_code.'-'.$p->plan_type => (int) $p->price])->all();
        $this->assertSame(40000, $prices['AR-MorningCombo']);
        $this->assertSame(50000, $prices['AR-NightCombo']);
        $this->assertSame(60000, $prices['STREAM-MorningCombo']);
        $this->assertSame(69000, $prices['STREAM-NightCombo']);
        $this->assertSame(20000, $prices['AR-Hourly']);
        $this->assertSame(27000, $prices['STREAM-Hourly']);
    }

    public function test_unpaid_invoice_blocks_request(): void
    {
        $pc = $this->pc('PC10');
        $sid = DB::table('play_sessions')->insertGetId(['session_code' => 'T-RQ1', 'computer_id' => $pc->id, 'customer_id' => 6,
            'opened_by' => 3, 'hourly_rate' => 20000, 'started_at' => now()->subHour()]);
        DB::table('invoices')->insert(['invoice_code' => 'T-RQINV1', 'session_id' => $sid, 'customer_id' => 6]);

        $this->login('customer6@cyberzone.test');
        $this->send('PC11')->assertSessionHasErrors('request'); // active session
        $this->get('/my/requests')->assertSee('You are already playing on a machine.');

        DB::table('play_sessions')->where('id', $sid)->update(['status' => 'Ended', 'ended_at' => now(), 'billed_minutes' => 60, 'closed_by' => 3]);
        DB::table('invoices')->where('session_id', $sid)->update(['play_amount' => 20000, 'total_amount' => 20000, 'status' => 'Unpaid', 'finalized_at' => now()]);
        $this->send('PC11')->assertSessionHasErrors('request');
        $this->get('/my/requests')->assertSee('You have an unpaid invoice');
        $this->get('/my/requests/new/PC11')->assertSee('You have an unpaid invoice')->assertDontSee('Send request');
        $this->assertSame('Available', $this->pc('PC11')->status);
    }

    public function test_dashboard_check_in_code_visibility(): void
    {
        $this->login('staff1@cyberzone.test');
        $this->get('/admin')->assertSee($this->code())->assertSee('Pending machine requests');
        $this->post('/logout');
        $this->login('admin@cyberzone.test');
        $this->get('/admin')->assertDontSee($this->code())->assertDontSee('check-in code');
    }

    public function test_command_expires_requests(): void
    {
        $pc = $this->pc('PC12');
        DB::table('play_requests')->insert(['customer_id' => 3, 'computer_id' => $pc->id,
            'requested_at' => now()->subMinutes(20), 'expires_at' => now()->subMinutes(10)]);
        $this->assertSame('Reserved', $this->pc('PC12')->status);
        $this->artisan('cz:expire-requests')->expectsOutput('1 request(s) expired.')->assertSuccessful();
        $this->assertSame('Available', $this->pc('PC12')->status);
    }
}
