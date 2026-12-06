<?php

use App\Services\BillingService;
use App\Services\CheckinCodeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// DatabaseTransactions only: every change is rolled back.
class SessionFlowTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('10:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function at(string $time): void
    {
        Carbon::setTestNow(Carbon::parse(date('Y-m-d').' '.$time.':00'));
    }

    private function later(int $minutes, int $seconds = 0): void
    {
        Carbon::setTestNow(now()->addMinutes($minutes)->addSeconds($seconds));
    }

    private function login(string $email): void
    {
        $this->post('/logout');
        $this->post('/login', ['email' => $email, 'password' => 'Cyber@123'])->assertRedirect();
    }

    private function open(array $data)
    {
        return $this->post('/admin/sessions', $data);
    }

    private function sessionOn(string $pc): object
    {
        return DB::table('play_sessions as s')->join('computers as c', 'c.id', '=', 's.computer_id')
            ->where('c.code', $pc)->orderByDesc('s.id')->first(['s.*']);
    }

    private function invoiceOf(object $s): object
    {
        return DB::table('invoices')->where('session_id', $s->id)->first();
    }

    private function pcStatus(string $pc): string
    {
        return DB::table('computers')->where('code', $pc)->value('status');
    }

    private function balance(int $customerId): int
    {
        return (int) DB::table('wallets')->where('customer_id', $customerId)->value('balance');
    }

    private function pay(int $invoiceId, array $data)
    {
        return $this->post("/admin/invoices/{$invoiceId}/pay", $data + ['idempotency_key' => (string) \Illuminate\Support\Str::uuid()]);
    }

    public function test_block_math(): void
    {
        $b = app(BillingService::class);
        $this->assertSame([1, 5000], $b->hourlyCharge(1, 20000));
        $this->assertSame([1, 5000], $b->hourlyCharge(900, 20000));
        $this->assertSame([2, 10000], $b->hourlyCharge(901, 20000));
        $this->assertSame([4, 20000], $b->hourlyCharge(3600, 20000));
        $this->assertSame([1, 6750], $b->hourlyCharge(900, 27000));
        $this->assertSame([0, 0], $b->hourlyCharge(0, 27000));
    }

    public function test_access(): void
    {
        $this->get('/admin/sessions')->assertRedirect('/login');
        $this->login('admin@cyberzone.test');
        $this->get('/admin/sessions')->assertForbidden();
        $this->get('/admin/invoices')->assertForbidden();
        $this->get('/admin/requests')->assertForbidden();
        $this->open(['computer' => 'PC01', 'plan_type' => 'Hourly', 'guest_name' => 'X'])->assertForbidden();
        $this->login('customer1@cyberzone.test');
        $this->get('/admin/sessions')->assertForbidden();
        $this->getJson('/api/admin/floor')->assertForbidden();
    }

    public function test_walk_in_hourly_cash(): void
    {
        $this->login('staff1@cyberzone.test');
        $this->get('/admin/sessions')->assertOk()->assertSee('PC01')->assertSee('Open');
        $this->get('/admin/sessions/open?computer=PC01')->assertOk()->assertSee('Open session · PC01');

        $this->open(['computer' => 'PC01', 'plan_type' => 'Hourly'])->assertSessionHasErrors('member');
        $this->open(['computer' => 'PC01', 'plan_type' => 'Hourly', 'guest_name' => 'Anh Tuan'])->assertSessionHasNoErrors()->assertRedirect('/admin/sessions');
        $this->assertSame('InUse', $this->pcStatus('PC01'));
        $s = $this->sessionOn('PC01');
        $this->assertSame(['Anh Tuan', 20000, 0], [$s->guest_name, (int) $s->hourly_rate, (int) $s->discount_percent]);
        $this->assertSame('Open', $this->invoiceOf($s)->status);
        $this->assertMatchesRegularExpression('/^S\d{6}-0001$/', $s->session_code);

        // second session on same PC rejected
        $this->open(['computer' => 'PC01', 'plan_type' => 'Hourly', 'guest_name' => 'B'])->assertSessionHasErrors('computer');

        $this->later(61); // 61 minutes -> 5 blocks
        $this->getJson('/api/admin/floor')->assertJsonFragment(['code' => 'PC01', 'status' => 'InUse', 'estimate' => 25000]);
        $this->get("/admin/sessions/{$s->id}/end")->assertOk()->assertSee('25,000 VND');
        $this->post("/admin/sessions/{$s->id}/end")->assertRedirect('/admin/invoices/'.$this->invoiceOf($s)->id);

        $inv = $this->invoiceOf($s);
        $this->assertSame(['Unpaid', 25000, 0, 25000], [$inv->status, (int) $inv->play_amount, (int) $inv->discount_amount, (int) $inv->total_amount]);
        $this->assertSame('Available', $this->pcStatus('PC01')); // machine free before payment
        $this->assertSame(75, (int) DB::table('play_sessions')->where('id', $s->id)->value('billed_minutes'));
        $this->post("/admin/sessions/{$s->id}/end")->assertSessionHasErrors('session');

        // pay: guest cannot use wallet, overpay rejected, cash OK, double submit ignored
        $this->pay($inv->id, ['method' => 'Wallet', 'amount' => 25000, 'pin' => '123456'])->assertSessionHasErrors('method');
        $this->pay($inv->id, ['method' => 'Cash', 'amount' => 30000])->assertSessionHasErrors('amount');
        $key = (string) \Illuminate\Support\Str::uuid();
        $this->post("/admin/invoices/{$inv->id}/pay", ['method' => 'Cash', 'amount' => 10000, 'idempotency_key' => $key])->assertSessionHas('success', 'Partial payment received.');
        $this->post("/admin/invoices/{$inv->id}/pay", ['method' => 'Cash', 'amount' => 10000, 'idempotency_key' => $key])->assertSessionHas('success', 'This payment was already recorded.');
        $this->pay($inv->id, ['method' => 'Cash', 'amount' => 15000])->assertSessionHas('success', 'Payment received. The invoice is fully paid.');
        $inv = $this->invoiceOf($s);
        $this->assertSame(['Paid', 25000], [$inv->status, (int) $inv->paid_amount]);
        $this->assertSame(2, DB::table('payments')->where('invoice_id', $inv->id)->count());
        $this->get("/admin/invoices/{$inv->id}")->assertOk()->assertDontSee('Collect payment');
    }

    public function test_member_discount_and_wallet_pin(): void
    {
        $this->login('staff1@cyberzone.test');
        // customer 6 = Silver 3%, wallet 500,000 ; STREAM PC21, 60 min = 4 x 6,750 = 27,000 ; discount 810
        $this->open(['computer' => 'PC21', 'plan_type' => 'Hourly', 'member' => '0911000006'])->assertSessionHasNoErrors();
        $s = $this->sessionOn('PC21');
        $this->assertSame([6, 27000, 3], [(int) $s->customer_id, (int) $s->hourly_rate, (int) $s->discount_percent]);

        // same member cannot open a second machine
        $this->open(['computer' => 'PC22', 'plan_type' => 'Hourly', 'member' => 'CUS0006'])->assertSessionHasErrors('member');

        $this->later(60);
        $this->post("/admin/sessions/{$s->id}/end");
        $inv = $this->invoiceOf($s);
        $this->assertSame([27000, 810, 26190], [(int) $inv->play_amount, (int) $inv->discount_amount, (int) $inv->total_amount]);

        // member with unpaid invoice cannot start again
        $this->open(['computer' => 'PC22', 'plan_type' => 'Hourly', 'member' => '0911000006'])->assertSessionHasErrors('member');

        $this->pay($inv->id, ['method' => 'Wallet', 'amount' => 26190, 'pin' => '000000'])->assertSessionHasErrors('pin');
        $this->assertSame(1, (int) DB::table('wallets')->where('customer_id', 6)->value('pin_failed_count'));
        $this->assertSame(500000, $this->balance(6));
        $this->pay($inv->id, ['method' => 'Wallet', 'amount' => 26190, 'pin' => '123456'])->assertSessionHasNoErrors();
        $this->assertSame(473810, $this->balance(6));
        $this->assertSame(0, (int) DB::table('wallets')->where('customer_id', 6)->value('pin_failed_count'));
        $this->assertSame('Paid', $this->invoiceOf($s)->status);
        $p = DB::table('payments')->where('invoice_id', $inv->id)->first();
        $this->assertSame(['Wallet', 1], [$p->method, (int) $p->wallet_pin_verified]);
        $this->assertSame(-26190, (int) DB::table('wallet_transactions')->where('id', $p->wallet_txn_id)->value('amount'));
    }

    public function test_pin_locks_after_five_wrong(): void
    {
        $this->login('staff1@cyberzone.test');
        $this->open(['computer' => 'PC02', 'plan_type' => 'Hourly', 'member' => 'CUS0001']);
        $s = $this->sessionOn('PC02');
        $this->later(10);
        $this->post("/admin/sessions/{$s->id}/end");
        $inv = $this->invoiceOf($s);
        for ($i = 1; $i <= 4; $i++) {
            $this->pay($inv->id, ['method' => 'Wallet', 'amount' => 5000, 'pin' => '999999'])->assertSessionHasErrors('pin');
        }
        $this->pay($inv->id, ['method' => 'Wallet', 'amount' => 5000, 'pin' => '999999'])
            ->assertSessionHasErrors(['pin' => 'Wrong PIN. The wallet PIN is now locked for 15 minutes.']);
        $this->pay($inv->id, ['method' => 'Wallet', 'amount' => 5000, 'pin' => '123456'])->assertSessionHasErrors('pin'); // locked even with right PIN
        $this->assertSame(200000, $this->balance(1));
        $this->later(16);
        $this->pay($inv->id, ['method' => 'Wallet', 'amount' => 5000, 'pin' => '123456'])->assertSessionHasNoErrors();
        $this->assertSame(195000, $this->balance(1));
    }

    public function test_combo_prepaid_by_wallet_auto_paid(): void
    {
        $this->login('staff1@cyberzone.test');
        // customer 4 Gold, 2,000,000 ; A&R morning combo 40,000
        $this->open(['computer' => 'PC03', 'plan_type' => 'MorningCombo', 'member' => 'CUS0004'])->assertSessionHasErrors('prepay_method');
        $this->open(['computer' => 'PC03', 'plan_type' => 'MorningCombo', 'member' => 'CUS0004', 'prepay_method' => 'Wallet', 'pin' => '111111'])->assertSessionHasErrors('pin');
        $this->assertSame('Available', $this->pcStatus('PC03'));
        $this->open(['computer' => 'PC03', 'plan_type' => 'MorningCombo', 'member' => 'CUS0004', 'prepay_method' => 'Wallet', 'pin' => '123456'])->assertSessionHasNoErrors();

        $s = $this->sessionOn('PC03');
        $this->assertSame([40000, now()->addMinutes(180)->format('Y-m-d H:i:s')], [(int) $s->combo_price, $s->combo_end_at]);
        $inv = $this->invoiceOf($s);
        $this->assertSame(['Open', 40000, 40000], [$inv->status, (int) $inv->total_amount, (int) $inv->paid_amount]);
        $this->assertSame(1960000, $this->balance(4));
        $this->assertSame('ComboPrepaid', DB::table('payments')->where('invoice_id', $inv->id)->value('purpose'));

        $this->later(120);
        $this->post("/admin/sessions/{$s->id}/end");
        $inv = $this->invoiceOf($s);
        $this->assertSame(['Paid', 40000, 0], [$inv->status, (int) $inv->total_amount, (int) $inv->discount_amount]);
        $this->assertNotNull($inv->paid_at);
    }

    public function test_combo_overtime_with_discount(): void
    {
        $this->at('14:30'); // last morning start is 15:00
        $this->login('staff1@cyberzone.test');
        // customer 4 Gold 5% ; STREAM morning 60,000 cash ; play 3h20 -> overtime 20 min = 2 blocks = 13,500 ; discount 5% of 13,500 = 675
        $this->open(['computer' => 'PC24', 'plan_type' => 'MorningCombo', 'member' => '0911000004', 'prepay_method' => 'Cash'])->assertSessionHasNoErrors();
        $s = $this->sessionOn('PC24');
        $this->later(200);
        $this->post("/admin/sessions/{$s->id}/end");
        $inv = $this->invoiceOf($s);
        $this->assertSame(['Unpaid', 73500, 675, 72825, 60000], [$inv->status, (int) $inv->play_amount, (int) $inv->discount_amount, (int) $inv->total_amount, (int) $inv->paid_amount]);
        $this->assertSame(210, (int) DB::table('play_sessions')->where('id', $s->id)->value('billed_minutes'));
        $this->pay($inv->id, ['method' => 'Cash', 'amount' => 12825])->assertSessionHasNoErrors();
        $this->assertSame('Paid', $this->invoiceOf($s)->status);
    }

    public function test_combo_not_allowed_outside_window(): void
    {
        $this->at('16:00');
        $this->login('staff1@cyberzone.test');
        $this->open(['computer' => 'PC05', 'plan_type' => 'MorningCombo', 'guest_name' => 'G', 'prepay_method' => 'Cash'])->assertSessionHasErrors('plan_type');
        $this->open(['computer' => 'PC05', 'plan_type' => 'NightCombo', 'guest_name' => 'G', 'prepay_method' => 'Cash'])->assertSessionHasErrors('plan_type');
        $this->assertSame('Available', $this->pcStatus('PC05'));
        $this->at('18:00');
        $this->open(['computer' => 'PC05', 'plan_type' => 'NightCombo', 'guest_name' => 'G', 'prepay_method' => 'Cash'])->assertSessionHasNoErrors();
        $this->assertSame(50000, (int) $this->sessionOn('PC05')->combo_price);
    }

    public function test_approve_and_reject_web_requests(): void
    {
        // customer 2 sends a request for PC06 (hourly)
        $this->login('customer2@cyberzone.test');
        $this->post('/my/requests', ['computer' => 'PC06', 'plan_type' => 'Hourly', 'checkin_code' => app(CheckinCodeService::class)->today()])->assertSessionHasNoErrors();
        $req = DB::table('play_requests')->where('customer_id', 2)->first();

        $this->login('staff2@cyberzone.test');
        $this->get('/admin/requests')->assertOk()->assertSee('PC06')->assertSee('Customer Two');
        // a reserved PC cannot be opened for someone else
        $this->open(['computer' => 'PC06', 'plan_type' => 'Hourly', 'guest_name' => 'Other'])->assertSessionHasErrors('computer');
        $this->get("/admin/sessions/open?request={$req->id}")->assertOk()->assertSee('Approve request &amp; start', false);
        $this->open(['computer' => 'PC06', 'plan_type' => 'Hourly', 'request_id' => $req->id])->assertSessionHasNoErrors();
        $this->assertSame('Approved', DB::table('play_requests')->where('id', $req->id)->value('status'));
        $s = $this->sessionOn('PC06');
        $this->assertSame([2, $req->id], [(int) $s->customer_id, (int) $s->request_id]);
        $this->assertSame('InUse', $this->pcStatus('PC06'));

        // customer 3 request -> reject with reason
        $this->login('customer3@cyberzone.test');
        $this->post('/my/requests', ['computer' => 'PC07', 'plan_type' => 'Hourly', 'checkin_code' => app(CheckinCodeService::class)->today()]);
        $req3 = DB::table('play_requests')->where('customer_id', 3)->first();
        $this->login('staff2@cyberzone.test');
        $this->post("/admin/requests/{$req3->id}/reject", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post("/admin/requests/{$req3->id}/reject", ['reason' => 'PC07 keyboard is broken'])->assertSessionHas('success');
        $this->assertSame('Available', $this->pcStatus('PC07'));
        $this->login('customer3@cyberzone.test');
        $this->get('/my/requests')->assertSee('Rejected')->assertSee('PC07 keyboard is broken');
    }

    public function test_expired_request_cannot_be_approved(): void
    {
        $this->login('customer2@cyberzone.test');
        $this->post('/my/requests', ['computer' => 'PC08', 'plan_type' => 'Hourly', 'checkin_code' => app(CheckinCodeService::class)->today()]);
        $req = DB::table('play_requests')->where('customer_id', 2)->first();
        $this->later(11);
        $this->login('staff1@cyberzone.test');
        $this->get("/admin/sessions/open?request={$req->id}")->assertRedirect('/admin/requests');
        $this->open(['computer' => 'PC08', 'plan_type' => 'Hourly', 'request_id' => $req->id])->assertSessionHasErrors('session');
        $this->assertSame('Available', $this->pcStatus('PC08'));
    }

    public function test_invoice_list_and_dashboard_menu(): void
    {
        $this->login('staff1@cyberzone.test');
        $this->open(['computer' => 'PC09', 'plan_type' => 'Hourly', 'guest_name' => 'Listed Guest']);
        $this->get('/admin/invoices?status=Open')->assertOk()->assertSee('Listed Guest');
        $this->get('/admin')->assertSee('Sessions')->assertSee('Invoices')->assertSee('Machine requests');
    }
}
