<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// DatabaseTransactions only: every change is rolled back.
class WalletFlowTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function login(string $email): void
    {
        $this->post('/login', ['email' => $email, 'password' => 'Cyber@123'])->assertRedirect();
    }

    private function startTopup(int $amount): string
    {
        $res = $this->post('/my/wallet/topup', ['amount' => $amount])->assertSessionHasNoErrors();
        $ref = session('pending_topup')['ref'];
        $res->assertRedirect("/my/wallet/gateway/{$ref}");

        return $ref;
    }

    private function wallet(int $customerId): object
    {
        return DB::table('wallets as w')->join('customers as c', 'c.id', '=', 'w.customer_id')
            ->join('membership_tiers as t', 't.id', '=', 'c.tier_id')
            ->where('w.customer_id', $customerId)->first(['w.balance', 'c.total_topup', 't.code as tier']);
    }

    public function test_access(): void
    {
        $this->get('/my/wallet')->assertRedirect('/login');
        $this->login('staff1@cyberzone.test');
        $this->get('/my/wallet')->assertForbidden();
        $this->post('/my/wallet/topup', ['amount' => 50000])->assertForbidden();
    }

    public function test_wallet_page_shows_own_data(): void
    {
        $this->login('customer1@cyberzone.test');
        $this->get('/my/wallet')->assertOk()->assertSee('200,000')->assertSee('Bronze')
            ->assertSee('Top up 300,000 VND more to reach Silver')->assertSee('Opening balance (demo data)');
        $this->get('/my/wallet')->assertDontSee('2,000,000'); // customer 4's balance must not appear
    }

    public function test_topup_pay_upgrades_tier_and_ledger_matches(): void
    {
        $this->login('customer1@cyberzone.test');
        $ref = $this->startTopup(300000);
        $this->get("/my/wallet/gateway/{$ref}")->assertOk()->assertSee('DEMO PAYMENT GATEWAY')->assertSee('300,000 VND');
        $this->assertSame(200000, (int) $this->wallet(1)->balance); // not paid yet

        $this->post("/my/wallet/gateway/{$ref}/pay")->assertRedirect('/my/wallet')
            ->assertSessionHas('success', fn ($m) => str_contains($m, '+300,000') && str_contains($m, 'now a Silver member'));
        $w = $this->wallet(1);
        $this->assertSame([500000, 500000, 'SILVER'], [(int) $w->balance, (int) $w->total_topup, $w->tier]);

        $txn = DB::table('wallet_transactions')->where('customer_id', 1)->orderByDesc('id')->first();
        $this->assertSame(['TopUpOnline', 300000, 500000, 8], [$txn->txn_type, (int) $txn->amount, (int) $txn->balance_after, (int) $txn->created_by]);
        $this->assertStringContainsString($ref, $txn->note);
        $this->assertSame((int) $w->balance, (int) DB::table('wallet_transactions')->where('customer_id', 1)->sum('amount'));

        // double pay: no second credit
        $this->post("/my/wallet/gateway/{$ref}/pay")->assertSessionHas('error');
        $this->assertSame(500000, (int) $this->wallet(1)->balance);
        $this->get("/my/wallet/gateway/{$ref}")->assertRedirect('/my/wallet');

        // Silver -> Gold needs 1,500,000 more; tier never goes down
        $this->get('/my/wallet')->assertSee('Top up 1,500,000 VND more to reach Gold');
    }

    public function test_cancel_adds_nothing(): void
    {
        $this->login('customer2@cyberzone.test');
        $before = DB::table('wallet_transactions')->count();
        $ref = $this->startTopup(100000);
        $this->post("/my/wallet/gateway/{$ref}/cancel")->assertSessionHas('error', 'Top-up cancelled. No money was added.');
        $this->post("/my/wallet/gateway/{$ref}/pay")->assertSessionHas('error');
        $this->assertSame($before, DB::table('wallet_transactions')->count());
        $this->assertSame(50000, (int) $this->wallet(2)->balance);
    }

    public function test_amount_rules_and_fake_ref(): void
    {
        $this->login('customer3@cyberzone.test');
        foreach ([9000, 5001000, 10500, -1000] as $bad) {
            $this->post('/my/wallet/topup', ['amount' => $bad])->assertSessionHasErrors('amount');
        }
        $ref = $this->startTopup(5000000);
        $this->post('/my/wallet/gateway/TOPFAKE/pay')->assertSessionHas('error');
        $this->assertSame(0, (int) $this->wallet(3)->balance);
        $this->post("/my/wallet/gateway/{$ref}/pay");
        $this->assertSame(['5000000', 'GOLD'], [(string) $this->wallet(3)->balance, $this->wallet(3)->tier]);
    }

    public function test_expired_gateway_link(): void
    {
        $this->login('customer5@cyberzone.test');
        $ref = $this->startTopup(50000);
        Carbon::setTestNow(now()->addMinutes(16));
        $this->post("/my/wallet/gateway/{$ref}/pay")->assertSessionHas('error');
        $this->assertSame(20000, (int) $this->wallet(5)->balance);
    }

    public function test_gold_member_shows_highest_tier(): void
    {
        $this->login('customer4@cyberzone.test');
        $this->get('/my/wallet')->assertSee('Gold')->assertSee('You are at the highest tier.');
    }
}
