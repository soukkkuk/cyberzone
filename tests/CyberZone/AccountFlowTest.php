<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

// DatabaseTransactions only: every change is rolled back.
class AccountFlowTest extends TestCase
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

    private function login(string $email, string $password = 'Cyber@123'): void
    {
        $this->post('/logout');
        $this->post('/login', ['email' => $email, 'password' => $password])->assertRedirect();
    }

    /** staff opens + ends an hourly session for a member, returns the invoice */
    private function unpaidInvoice(string $pc, string $member, int $minutes): object
    {
        $this->login('staff1@cyberzone.test');
        $this->post('/admin/sessions', ['computer' => $pc, 'plan_type' => 'Hourly', 'member' => $member])->assertSessionHasNoErrors();
        $s = DB::table('play_sessions')->orderByDesc('id')->first();
        Carbon::setTestNow(now()->addMinutes($minutes));
        $this->post("/admin/sessions/{$s->id}/end")->assertSessionHasNoErrors();

        return DB::table('invoices')->where('session_id', $s->id)->first();
    }

    private function payOnline(int $invoiceId, string $pin, ?string $key = null)
    {
        return $this->post("/my/history/{$invoiceId}/pay", ['pin' => $pin, 'idempotency_key' => $key ?? (string) Str::uuid()]);
    }

    public function test_profile_update(): void
    {
        $this->login('customer1@cyberzone.test');
        $this->get('/my/profile')->assertOk()->assertSee('CUS0001')->assertSee('Your PIN is set');
        $this->post('/my/profile', ['full_name' => 'Customer One Renamed', 'phone' => '0911000002'])->assertSessionHasErrors('phone');
        $this->post('/my/profile', ['full_name' => 'Customer One Renamed', 'phone' => '0987654321'])->assertSessionHasNoErrors();
        $this->assertSame(['Customer One Renamed', '0987654321'], array_values((array) DB::table('customers')->where('id', 1)->first(['full_name', 'phone'])));

        $this->login('staff1@cyberzone.test');
        $this->get('/my/profile')->assertForbidden();
    }

    public function test_change_password(): void
    {
        $this->login('customer2@cyberzone.test');
        $this->post('/my/profile/password', ['current_password' => 'wrong', 'password' => 'NewPass@1', 'password_confirmation' => 'NewPass@1'])->assertSessionHasErrors('current_password');
        $this->post('/my/profile/password', ['current_password' => 'Cyber@123', 'password' => 'NewPass@1', 'password_confirmation' => 'NewPass@1'])->assertSessionHasNoErrors();
        $this->post('/logout');
        $this->post('/login', ['email' => 'customer2@cyberzone.test', 'password' => 'Cyber@123'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'customer2@cyberzone.test', 'password' => 'NewPass@1'])->assertRedirect('/');
    }

    public function test_set_pin(): void
    {
        $this->login('customer3@cyberzone.test');
        $this->post('/my/profile/pin', ['pin' => '482915', 'pin_confirmation' => '482915', 'pin_password' => 'bad'])->assertSessionHasErrors('pin_password');
        $this->post('/my/profile/pin', ['pin' => '111111', 'pin_confirmation' => '111111', 'pin_password' => 'Cyber@123'])->assertSessionHasErrors('pin');
        $this->post('/my/profile/pin', ['pin' => '123456', 'pin_confirmation' => '123456', 'pin_password' => 'Cyber@123'])->assertSessionHasErrors('pin');
        $this->post('/my/profile/pin', ['pin' => '48291', 'pin_confirmation' => '48291', 'pin_password' => 'Cyber@123'])->assertSessionHasErrors('pin');
        $this->post('/my/profile/pin', ['pin' => '482915', 'pin_confirmation' => '482916', 'pin_password' => 'Cyber@123'])->assertSessionHasErrors('pin');

        DB::table('wallets')->where('customer_id', 3)->update(['pin_failed_count' => 3, 'pin_locked_until' => now()->addMinutes(5)]);
        $this->post('/my/profile/pin', ['pin' => '482915', 'pin_confirmation' => '482915', 'pin_password' => 'Cyber@123'])->assertSessionHasNoErrors();
        $w = DB::table('wallets')->where('customer_id', 3)->first();
        $this->assertTrue(Hash::check('482915', $w->pin_hash));
        $this->assertSame([0, null], [(int) $w->pin_failed_count, $w->pin_locked_until]);
    }

    public function test_new_member_without_pin_cannot_pay_online(): void
    {
        $this->post('/register', ['full_name' => 'No Pin', 'phone' => '0988888888', 'email' => 'nopin@cyberzone.test',
            'password' => 'Cyber@123', 'password_confirmation' => 'Cyber@123'])->assertRedirect('/');
        $cid = (int) DB::table('customers')->where('phone', '0988888888')->value('id');
        $this->get('/my/profile')->assertSee('You have not set a PIN yet');
        $inv = $this->unpaidInvoice('PC11', '0988888888', 15);
        $this->login('nopin@cyberzone.test');
        $this->get("/my/history/{$inv->id}")->assertOk()->assertSee('Set your wallet PIN');
        $this->payOnline($inv->id, '482915')->assertSessionHasErrors('pin');
        $this->assertSame('Unpaid', DB::table('invoices')->where('id', $inv->id)->value('status'));
        $this->assertSame($cid, (int) $inv->customer_id);
    }

    public function test_pay_own_invoice_with_pin(): void
    {
        $inv = $this->unpaidInvoice('PC12', 'CUS0001', 30); // A&R 30 min = 10,000, Bronze
        $this->assertSame(10000, (int) $inv->total_amount);

        $this->login('customer1@cyberzone.test');
        $this->get('/my/history')->assertOk()->assertSee($inv->invoice_code)->assertSee('is unpaid')->assertSee('Pay now');
        $this->get('/my/requests')->assertSee('Pay it now');
        $this->get("/my/history/{$inv->id}")->assertOk()->assertSee('Pay 10,000 VND');

        $this->payOnline($inv->id, '999999')->assertSessionHasErrors(['pin' => 'Wrong PIN. 4 attempt(s) left.']);
        $this->assertSame(200000, (int) DB::table('wallets')->where('customer_id', 1)->value('balance'));

        $key = (string) Str::uuid();
        $this->payOnline($inv->id, '123456', $key)->assertSessionHas('success');
        $this->payOnline($inv->id, '123456', $key)->assertSessionHas('success', 'This invoice is already paid.');
        $i = DB::table('invoices')->where('id', $inv->id)->first();
        $this->assertSame(['Paid', 10000], [$i->status, (int) $i->paid_amount]);
        $this->assertSame(190000, (int) DB::table('wallets')->where('customer_id', 1)->value('balance'));
        $p = DB::table('payments')->where('invoice_id', $inv->id)->first();
        $this->assertSame(['Wallet', 1, 8], [$p->method, (int) $p->wallet_pin_verified, (int) $p->received_by]);
        $this->get('/my/requests')->assertSee('Choose a machine'); // no longer blocked
    }

    public function test_not_enough_balance(): void
    {
        $inv = $this->unpaidInvoice('PC23', 'CUS0005', 120); // STREAM 2h = 54,000 ; balance 20,000
        $this->login('customer5@cyberzone.test');
        $this->get("/my/history/{$inv->id}")->assertSee('Not enough balance');
        $this->payOnline($inv->id, '123456')->assertSessionHasErrors('pin');
        $this->assertSame(0, (int) DB::table('wallets')->where('customer_id', 5)->value('pin_failed_count')); // PIN not even checked
        $this->assertSame('Unpaid', DB::table('invoices')->where('id', $inv->id)->value('status'));
    }

    public function test_cannot_see_or_pay_other_customers_invoice(): void
    {
        $inv = $this->unpaidInvoice('PC13', 'CUS0006', 15);
        $this->login('customer1@cyberzone.test');
        $this->get("/my/history/{$inv->id}")->assertNotFound();
        $this->payOnline($inv->id, '123456')->assertNotFound();
        $this->get('/my/history')->assertDontSee($inv->invoice_code);
        $this->assertSame(500000, (int) DB::table('wallets')->where('customer_id', 6)->value('balance'));
    }

    public function test_navbar_account_menu(): void
    {
        $this->login('customer1@cyberzone.test');
        $this->get('/')->assertSee('History &amp; invoices', false)->assertSee('Profile &amp; PIN', false)->assertSee('/my/wallet', false);
        $this->login('staff1@cyberzone.test');
        $this->get('/')->assertDontSee('Profile &amp; PIN', false);
    }
}
