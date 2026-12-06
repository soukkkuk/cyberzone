<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// DatabaseTransactions only: every change is rolled back.
class CustomerAdminTest extends TestCase
{
    use DatabaseTransactions;

    private function login(string $email, string $password = 'Cyber@123'): void
    {
        $this->post('/logout');
        $this->post('/login', ['email' => $email, 'password' => $password])->assertRedirect();
    }

    private function grant(string $staffEmail, string $permission): void
    {
        DB::table('user_permissions')->insert([
            'user_id' => DB::table('users')->where('email', $staffEmail)->value('id'),
            'permission_id' => DB::table('permissions')->where('code', $permission)->value('id'),
            'granted_by' => 2,
        ]);
    }

    private function balance(int $id): int
    {
        return (int) DB::table('wallets')->where('customer_id', $id)->value('balance');
    }

    public function test_staff_default_rights(): void
    {
        $this->login('staff1@cyberzone.test');
        $this->get('/admin/customers')->assertOk()->assertSee('CUS0001')->assertDontSee('New member')->assertDontSee('Wallet</th>', false);
        $this->get('/admin/customers?q=0911000004')->assertSee('Customer Four')->assertDontSee('Customer One');
        $this->get('/admin/customers/1')->assertOk()->assertSee('Cash top-up')->assertDontSee('Adjust wallet')->assertDontSee('Wallet history');
        $this->get('/admin/customers/new')->assertForbidden();
        $this->post('/admin/customers/1/adjust', ['direction' => 'In', 'amount' => 1000, 'reason' => 'test reason'])->assertForbidden();
        $this->post('/admin/customers/1', ['full_name' => 'X', 'phone' => '0911000001'])->assertForbidden();
        $this->login('admin@cyberzone.test');
        $this->get('/admin/customers')->assertForbidden();
    }

    public function test_cash_topup_upgrades_tier_and_logs(): void
    {
        $this->login('staff1@cyberzone.test');
        $this->post('/admin/customers/1/topup', ['amount' => 5500])->assertSessionHasErrors('amount');
        $this->post('/admin/customers/1/topup', ['amount' => 300000])->assertSessionHas('success', fn ($m) => str_contains($m, 'Upgraded to Silver'));
        $this->assertSame(500000, $this->balance(1));
        $c = DB::table('customers')->where('id', 1)->first();
        $this->assertSame([500000, 2], [(int) $c->total_topup, (int) $c->tier_id]);
        $t = DB::table('wallet_transactions')->where('customer_id', 1)->orderByDesc('id')->first();
        $this->assertSame(['TopUpCash', 3], [$t->txn_type, (int) $t->created_by]);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'wallet.topup_cash')->where('entity_id', 1)->count());
    }

    public function test_manager_adjust(): void
    {
        $this->login('manager@cyberzone.test');
        $this->get('/admin/customers/5')->assertSee('Adjust wallet')->assertSee('Wallet history')->assertSee('20,000');
        $this->post('/admin/customers/5/adjust', ['direction' => 'In', 'amount' => 5000, 'reason' => ''])->assertSessionHasErrors('reason');
        $this->post('/admin/customers/5/adjust', ['direction' => 'Out', 'amount' => 50000, 'reason' => 'Wrong top-up yesterday'])->assertSessionHasErrors('amount');
        $this->assertSame(20000, $this->balance(5));
        $this->post('/admin/customers/5/adjust', ['direction' => 'In', 'amount' => 5000, 'reason' => 'Compensation for PC fault'])->assertSessionHasNoErrors();
        $this->post('/admin/customers/5/adjust', ['direction' => 'Out', 'amount' => 2000, 'reason' => 'Correction of the compensation'])->assertSessionHasNoErrors();
        $this->assertSame(23000, $this->balance(5));
        $this->assertSame(20000, (int) DB::table('customers')->where('id', 5)->value('total_topup')); // adjustments are not top-ups
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'wallet.adjust')->count());
        $this->get('/admin/customers/5')->assertSee('Compensation for PC fault');
    }

    public function test_manager_creates_member_with_temp_password(): void
    {
        $this->login('manager@cyberzone.test');
        $this->post('/admin/customers', ['full_name' => 'Counter Member', 'phone' => '0911000001', 'email' => 'cm@cyberzone.test'])->assertSessionHasErrors('phone');
        $res = $this->post('/admin/customers', ['full_name' => 'Counter Member', 'phone' => '0977000000', 'email' => 'cm@cyberzone.test']);
        $temp = session('temp_password');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{8}$/', $temp);
        $c = DB::table('customers')->where('phone', '0977000000')->first();
        $res->assertRedirect('/admin/customers/'.$c->id);
        $this->assertSame('CUS0007', $c->customer_code);
        $this->get('/admin/customers/'.$c->id)->assertSee($temp)->assertSee('Shown only once');
        $this->get('/admin/customers/'.$c->id)->assertDontSee($temp); // second view: gone
        $this->assertSame(0, $this->balance($c->id));
        $this->assertNull(DB::table('wallets')->where('customer_id', $c->id)->value('pin_hash'));

        // the customer can log in with the temporary password
        $this->post('/logout');
        $this->post('/login', ['email' => 'cm@cyberzone.test', 'password' => $temp])->assertRedirect('/');

        // edit
        $this->login('manager@cyberzone.test');
        $this->post('/admin/customers/'.$c->id, ['full_name' => 'Counter Member 2', 'phone' => '0977000001', 'note' => 'VIP'])->assertSessionHasNoErrors();
        $this->assertSame('Counter Member 2', DB::table('customers')->where('id', $c->id)->value('full_name'));
    }

    public function test_granted_staff_gets_extra_rights(): void
    {
        $this->grant('staff2@cyberzone.test', 'customer.manage');
        $this->grant('staff2@cyberzone.test', 'wallet.view');
        $this->login('staff2@cyberzone.test');
        $this->get('/admin/customers')->assertSee('New member');
        $this->get('/admin/customers/4')->assertSee('Wallet history')->assertSee('2,000,000')->assertDontSee('Adjust wallet');
    }

    public function test_web_registration_still_works(): void
    {
        $this->post('/register', ['full_name' => 'Web Member', 'phone' => '0966000000', 'email' => 'web@cyberzone.test',
            'password' => 'Cyber@123', 'password_confirmation' => 'Cyber@123'])->assertRedirect('/');
        $this->assertAuthenticated();
        $this->assertSame('CUS0007', DB::table('customers')->where('phone', '0966000000')->value('customer_code'));
    }
}
