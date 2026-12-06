<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// DatabaseTransactions only: every change is rolled back. Never RefreshDatabase here.
class AuthCheckTest extends TestCase
{
    use DatabaseTransactions;

    private function login(string $email)
    {
        // seed demo password from 02_seed.sql
        return $this->post('/login', ['email' => $email, 'password' => 'Cyber@123']);
    }

    public function test_environment(): void
    {
        $this->assertSame('mysql', DB::getDefaultConnection());
        $this->assertSame('cyberzone_test', DB::getDatabaseName());
    }

    public function test_public_pages(): void
    {
        $this->get('/')->assertOk()->assertSee('Your Game')->assertSee('25/25', false)->assertSee('20,000 VND/hour');
        $this->get('/pricing')->assertOk()
            ->assertSee('5,000 VND per 15 minutes')->assertSee('6,750 VND per 15 minutes')
            ->assertSee('40,000')->assertSee('50,000')->assertSee('60,000')->assertSee('69,000')
            ->assertDontSee('80,000')->assertDontSee('90,000')
            ->assertSee('Evening combo')->assertSee('Start between 06:00 and 15:00')->assertSee('Start between 18:00 and 03:00')
            ->assertSee('Gold');
        $this->get('/machines')->assertOk()->assertSee('PC01')->assertSee('PC25')->assertSee('STREAM zone');
        $this->getJson('/api/machines')->assertOk()->assertJsonCount(25, 'machines')
            ->assertJsonPath('machines.0.code', 'PC01')->assertJsonPath('machines.0.mine', false);
        $this->get('/login')->assertOk();
        $this->get('/register')->assertOk();
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_admin(): void
    {
        $this->login('admin@cyberzone.test')->assertRedirect('/admin');
        $this->get('/admin')->assertOk()->assertSee('account.view')->assertDontSee('Maintenance');
        $this->get('/admin/computers')->assertForbidden();
    }

    public function test_manager(): void
    {
        $this->login('manager@cyberzone.test')->assertRedirect('/admin');
        $this->get('/admin')->assertOk()->assertSee('Your permissions (43)')->assertSee('Maintenance');
        $this->get('/admin/computers')->assertOk()->assertSee('PC25');
        $this->get('/login')->assertRedirect('/admin');
    }

    public function test_staff_with_extra_permission(): void
    {
        $this->login('staff1@cyberzone.test')->assertRedirect('/admin');
        $this->get('/admin')->assertSee('Your permissions (15)');

        $user = auth()->user();
        foreach (['wallet.view', 'purchase.confirm'] as $code) {
            DB::table('user_permissions')->insert([
                'user_id' => $user->id,
                'permission_id' => DB::table('permissions')->where('code', $code)->value('id'),
                'granted_by' => 2,
            ]);
        }
        $fresh = $user->fresh();
        $this->assertTrue($fresh->hasPermission('wallet.view'));
        $this->assertFalse($fresh->hasPermission('purchase.confirm'), 'non grantable must be ignored');
    }

    public function test_customer(): void
    {
        $this->login('customer1@cyberzone.test')->assertRedirect('/');
        $this->get('/')->assertOk()->assertSee('200,000 VND')->assertSee('Bronze');
        $this->get('/admin')->assertForbidden();
        $this->get('/admin/computers')->assertForbidden();
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_reserved_shows_your_request_only_to_owner(): void
    {
        // customer 2 (user 9) requests PC04 -> trigger sets PC04 Reserved
        $pc04 = DB::table('computers')->where('code', 'PC04')->value('id');
        DB::table('play_requests')->insert(['customer_id' => 2, 'computer_id' => $pc04, 'expires_at' => now()->addMinutes(10)]);

        $this->login('customer2@cyberzone.test');
        $this->getJson('/api/machines')->assertJsonPath('machines.3.code', 'PC04')
            ->assertJsonPath('machines.3.status', 'Reserved')->assertJsonPath('machines.3.mine', true);
        $this->get('/machines')->assertSee('Your request');
        $this->post('/logout');

        $this->login('customer1@cyberzone.test');
        $this->getJson('/api/machines')->assertJsonPath('machines.3.status', 'Reserved')->assertJsonPath('machines.3.mine', false);
    }

    public function test_admin_sidebar_follows_permissions(): void
    {
        $this->login('staff1@cyberzone.test');
        $this->get('/admin')->assertSee('Computers')->assertSee('Available');
        $this->post('/logout');
        $this->login('admin@cyberzone.test');
        $this->get('/admin')->assertDontSee('admin/computers');
    }

    public function test_wrong_password_and_locked(): void
    {
        $this->post('/login', ['email' => 'customer2@cyberzone.test', 'password' => 'wrong-pass'])->assertSessionHasErrors('email');
        $this->assertGuest();
        DB::table('users')->where('email', 'customer2@cyberzone.test')->update(['status' => 'Locked']);
        $this->login('customer2@cyberzone.test')->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_locked_while_logged_in(): void
    {
        $this->login('staff2@cyberzone.test');
        DB::table('users')->where('email', 'staff2@cyberzone.test')->update(['status' => 'Locked']);
        auth()->forgetGuards();
        $this->get('/admin')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_register(): void
    {
        $this->post('/register', [
            'full_name' => 'Test Member', 'phone' => '0999999999', 'email' => 'new.member@cyberzone.test',
            'password' => 'Cyber@123', 'password_confirmation' => 'Cyber@123',
        ])->assertSessionHasNoErrors()->assertRedirect('/');

        $customer = auth()->user()->customer;
        $this->assertSame('CUS0007', $customer->customer_code);
        $this->assertSame(0, (int) $customer->wallet->balance);
        $this->get('/')->assertSee('Test Member');
    }

    public function test_register_validation(): void
    {
        $this->post('/register', [
            'full_name' => 'X', 'phone' => '0911000001', 'email' => 'customer1@cyberzone.test',
            'password' => 'short', 'password_confirmation' => 'short',
        ])->assertSessionHasErrors(['phone', 'email', 'password']);
    }
}
