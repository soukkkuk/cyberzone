<?php

use App\Services\CheckinCodeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// Runs on cyberzone_test. DatabaseTransactions: every change is rolled back.
class AdminAreaTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function login(string $email, string $password = 'Cyber@123')
    {
        $this->post('/logout');

        return $this->post('/login', ['email' => $email, 'password' => $password]);
    }

    private function pid(string $code): int
    {
        return (int) DB::table('permissions')->where('code', $code)->value('id');
    }

    public function test_accounts(): void
    {
        $this->login('manager@cyberzone.test');
        $this->get('/admin/accounts')->assertForbidden();

        $this->login('admin@cyberzone.test');
        $this->get('/admin/accounts')->assertOk()->assertSee('customer6@cyberzone.test')->assertSee('Nguyen Van An');
        $this->post('/admin/accounts', ['email' => 'staff1@cyberzone.test', 'role_code' => 'STAFF'])->assertSessionHasErrors('email');
        $this->post('/admin/accounts', ['email' => 'x@cyberzone.test', 'role_code' => 'CUSTOMER'])->assertSessionHasErrors('role_code');
        $this->post('/admin/accounts', ['email' => 'staff6@cyberzone.test', 'role_code' => 'STAFF'])->assertSessionHasNoErrors();
        $temp = session('temp_password');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{10}$/', $temp);
        $this->get('/admin/accounts')->assertSee($temp);     // the page shown right after creating
        $this->get('/admin/accounts')->assertDontSee($temp); // gone on the next load: shown once only
        $id = (int) DB::table('users')->where('email', 'staff6@cyberzone.test')->value('id');

        $this->login('staff6@cyberzone.test', $temp)->assertRedirect('/admin');
        $this->get('/admin')->assertSee('Your permissions (15)');

        // reset password
        $this->login('admin@cyberzone.test');
        $this->post("/admin/accounts/{$id}/reset")->assertSessionHas('temp_password');
        $temp2 = session('temp_password');
        $this->login('staff6@cyberzone.test', $temp)->assertSessionHasErrors('email');
        $this->login('staff6@cyberzone.test', $temp2)->assertRedirect('/admin');

        // lock / unlock ; cannot lock yourself
        $this->login('admin@cyberzone.test');
        $this->post("/admin/accounts/{$id}/lock")->assertSessionHas('success');
        $this->login('staff6@cyberzone.test', $temp2)->assertSessionHasErrors('email');
        $this->login('admin@cyberzone.test');
        $this->post('/admin/accounts/1/lock')->assertStatus(422);
        $this->post("/admin/accounts/{$id}/lock");
        $this->assertSame('Active', DB::table('users')->where('id', $id)->value('status'));
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'account.create')->count());
        $this->assertSame(2, DB::table('audit_logs')->whereIn('action', ['account.lock', 'account.unlock'])->count());
    }

    public function test_roles_matrix_is_read_only(): void
    {
        $this->login('admin@cyberzone.test');
        $this->get('/admin/roles')->assertOk()->assertSee('session.open')->assertSee('grantable')->assertSee('Read-only');
        $this->post('/admin/roles', ['x' => 1])->assertStatus(405);
        $this->login('manager@cyberzone.test');
        $this->get('/admin/roles')->assertForbidden();
    }

    public function test_manager_grants_staff_permissions(): void
    {
        $this->login('admin@cyberzone.test');
        $this->get('/admin/staff-permissions')->assertForbidden(); // Admin does not run the business

        $this->login('manager@cyberzone.test');
        $this->get('/admin/staff-permissions')->assertOk()->assertSee('Le Van Cuong')->assertSee('stock.view');
        $this->post('/admin/staff-permissions/4', ['permissions' => [$this->pid('purchase.confirm')]])->assertSessionHasErrors(); // not grantable
        $this->post('/admin/staff-permissions/2', ['permissions' => [$this->pid('stock.view')]])->assertNotFound();  // user 2 is the manager
        $this->post('/admin/staff-permissions/4', ['permissions' => [$this->pid('stock.view'), $this->pid('wallet.view')]])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('user_permissions')->where('user_id', 4)->where('granted_by', 2)->count());

        $this->login('staff2@cyberzone.test');
        $this->get('/admin/stock')->assertOk();
        $this->get('/admin')->assertSee('Your permissions (17)');

        $this->login('manager@cyberzone.test');
        $this->post('/admin/staff-permissions/4', ['permissions' => [$this->pid('wallet.view')]]);
        $this->login('staff2@cyberzone.test');
        $this->get('/admin/stock')->assertForbidden();
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'staff.permission.assign')->count());
    }

    public function test_settings_and_audit(): void
    {
        $this->login('manager@cyberzone.test');
        $this->get('/admin/settings')->assertForbidden();
        $this->get('/admin/audit')->assertForbidden();

        $this->login('admin@cyberzone.test');
        $this->get('/admin/settings')->assertOk()->assertSee('REQUEST_HOLD_MINUTES')->assertSee('read-only');
        $this->post('/admin/settings/REQUEST_HOLD_MINUTES', ['value' => 0])->assertSessionHasErrors('value');
        $this->post('/admin/settings/BILLING_BLOCK_MINUTES', ['value' => 10])->assertSessionHasErrors('value');
        $this->post('/admin/settings/COMBO_DURATION_MINUTES', ['value' => 200])->assertSessionHasErrors('value');
        $this->post('/admin/settings/REQUEST_HOLD_MINUTES', ['value' => 15])->assertSessionHasNoErrors();
        $this->assertSame(['15', 1], array_values((array) DB::table('system_settings')->where('setting_key', 'REQUEST_HOLD_MINUTES')->first(['setting_value', 'updated_by'])));

        // the new hold time is used by machine requests
        Carbon::setTestNow(Carbon::parse(date('Y-m-d').' 10:00:00'));
        $this->login('customer1@cyberzone.test');
        $this->post('/my/requests', ['computer' => 'PC05', 'plan_type' => 'Hourly', 'checkin_code' => app(CheckinCodeService::class)->today()])->assertSessionHasNoErrors();
        $this->assertSame(now()->addMinutes(15)->format('Y-m-d H:i:s'), DB::table('play_requests')->value('expires_at'));

        $this->login('admin@cyberzone.test');
        $this->get('/admin/audit')->assertOk()->assertSee('system.config')->assertSee('REQUEST_HOLD_MINUTES: 10 -&gt; 15', false);
        $this->get('/admin/audit?action=system.config')->assertSee('admin@cyberzone.test');
    }
}
