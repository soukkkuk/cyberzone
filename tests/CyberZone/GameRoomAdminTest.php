<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// DatabaseTransactions only: every change is rolled back.
class GameRoomAdminTest extends TestCase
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

    private function pc(string $code): object
    {
        return DB::table('computers')->where('code', $code)->first();
    }

    public function test_permissions(): void
    {
        $this->login('staff1@cyberzone.test');
        $this->get('/admin/computers')->assertOk()->assertDontSee('Add machine')->assertDontSee('Retire');
        $this->get('/admin/computers/new')->assertForbidden();
        $this->get('/admin/maintenance')->assertForbidden();
        $this->get('/admin/pricing')->assertForbidden();
        // Manager grants maintenance.manage (grantable) to staff1
        DB::table('user_permissions')->insert(['user_id' => 3, 'permission_id' => DB::table('permissions')->where('code', 'maintenance.manage')->value('id'), 'granted_by' => 2]);
        $this->login('staff1@cyberzone.test');
        $this->get('/admin/maintenance')->assertOk();
        $this->login('admin@cyberzone.test');
        $this->get('/admin/computers')->assertForbidden();
    }

    public function test_add_edit_retire_machine(): void
    {
        $this->login('manager@cyberzone.test');
        $data = ['code' => 'PC26', 'computer_type_id' => 2, 'cpu' => 'Intel Core i7-12700', 'ram_gb' => 32, 'vga' => 'RTX 3070', 'monitor' => '27 inch 240Hz'];
        $this->post('/admin/computers', ['code' => 'PC01'] + $data)->assertSessionHasErrors('code');
        $this->post('/admin/computers', ['code' => 'X26'] + $data)->assertSessionHasErrors('code');
        $this->post('/admin/computers', $data)->assertRedirect('/admin/computers');
        $pc = $this->pc('PC26');
        $this->assertSame(['Available', 1, 'PC26'], [$pc->status, (int) $pc->is_active, $pc->name]);

        // shows on the customer website and is bookable
        $this->getJson('/api/machines')->assertJsonFragment(['code' => 'PC26', 'status' => 'Available']);

        $this->post("/admin/computers/{$pc->id}", ['vga' => 'RTX 4070'] + $data)->assertSessionHasNoErrors();
        $this->assertSame('RTX 4070', $this->pc('PC26')->vga);

        // cannot retire a machine in use
        $this->post('/admin/sessions', ['computer' => 'PC26', 'plan_type' => 'Hourly', 'guest_name' => 'G']);
        $this->post("/admin/computers/{$pc->id}/toggle")->assertSessionHas('error');
        $this->assertSame(1, (int) $this->pc('PC26')->is_active);
        $s = DB::table('play_sessions')->where('computer_id', $pc->id)->first();
        $this->post("/admin/sessions/{$s->id}/end");

        $this->post("/admin/computers/{$pc->id}/toggle")->assertSessionHas('success');
        $this->assertSame(0, (int) $this->pc('PC26')->is_active);
        $this->getJson('/api/machines')->assertJsonMissing(['code' => 'PC26']);
        $this->post('/admin/sessions', ['computer' => 'PC26', 'plan_type' => 'Hourly', 'guest_name' => 'G'])->assertSessionHasErrors();
        $this->get('/admin/computers?inactive=1')->assertSee('Retired');
        $this->assertSame(3, DB::table('audit_logs')->where('entity_type', 'computer')->count());
    }

    public function test_maintenance_cycle(): void
    {
        $this->login('manager@cyberzone.test');
        $pc = $this->pc('PC07');
        $this->post('/admin/maintenance', ['computer_id' => $pc->id, 'issue' => 'Mouse not working'])->assertSessionHasNoErrors();
        $this->assertSame('Maintenance', $this->pc('PC07')->status);
        $this->getJson('/api/machines')->assertJsonFragment(['code' => 'PC07', 'status' => 'Maintenance']);

        // BR02: no session on a machine under maintenance; no second open record
        $this->post('/admin/sessions', ['computer' => 'PC07', 'plan_type' => 'Hourly', 'guest_name' => 'G'])->assertSessionHasErrors('computer');
        $this->post('/admin/maintenance', ['computer_id' => $pc->id, 'issue' => 'again'])->assertSessionHasErrors('computer_id');
        $this->get('/admin/maintenance')->assertSee('Mouse not working')->assertSee('Mark fixed');

        $log = DB::table('maintenance_logs')->where('computer_id', $pc->id)->first();
        $this->post("/admin/maintenance/{$log->id}/finish", ['note' => 'Replaced mouse'])->assertSessionHas('success');
        $after = $this->pc('PC07');
        $this->assertSame(['Available', date('Y-m-d')], [$after->status, $after->last_maintenance_date]);
        $this->assertSame(['Done', 2], [DB::table('maintenance_logs')->where('id', $log->id)->value('status'), (int) DB::table('maintenance_logs')->where('id', $log->id)->value('resolved_by')]);
        $this->post("/admin/maintenance/{$log->id}/finish")->assertSessionHas('error');
    }

    public function test_busy_machine_cannot_go_to_maintenance(): void
    {
        $this->login('manager@cyberzone.test');
        $this->post('/admin/sessions', ['computer' => 'PC08', 'plan_type' => 'Hourly', 'guest_name' => 'G']);
        $this->post('/admin/maintenance', ['computer_id' => $this->pc('PC08')->id, 'issue' => 'x'])->assertSessionHasErrors('computer_id');
        $this->assertSame('InUse', $this->pc('PC08')->status);
    }

    public function test_new_price_version(): void
    {
        $this->login('manager@cyberzone.test');
        $this->get('/admin/pricing')->assertOk()->assertSee('20,000')->assertSee('Price history');
        $this->post('/admin/pricing', ['computer_type_id' => 1, 'plan_type' => 'Hourly', 'price' => 22002, 'effective_from' => now()->toDateString()])->assertSessionHasErrors('price');
        $this->post('/admin/pricing', ['computer_type_id' => 1, 'plan_type' => 'Hourly', 'price' => 22000, 'effective_from' => now()->subDay()->toDateString()])->assertSessionHasErrors('effective_from');
        // a running session keeps its old price snapshot
        $this->post('/admin/sessions', ['computer' => 'PC09', 'plan_type' => 'Hourly', 'guest_name' => 'G']);
        $this->post('/admin/pricing', ['computer_type_id' => 1, 'plan_type' => 'Hourly', 'price' => 24000, 'effective_from' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->post('/admin/pricing', ['computer_type_id' => 1, 'plan_type' => 'Hourly', 'price' => 24000, 'effective_from' => now()->toDateString()])->assertSessionHasErrors('effective_from');
        $this->post('/admin/pricing', ['computer_type_id' => 2, 'plan_type' => 'NightCombo', 'price' => 70000, 'effective_from' => now()->addDays(3)->toDateString()])->assertSessionHasNoErrors();

        $this->get('/pricing')->assertSee('24,000')->assertSee('6,000 VND per 15 minutes')->assertSee('69,000'); // night 70K starts later
        $s = DB::table('play_sessions')->first();
        $this->assertSame(20000, (int) $s->hourly_rate);
        $this->post('/admin/sessions', ['computer' => 'PC10', 'plan_type' => 'Hourly', 'guest_name' => 'H']);
        $this->assertSame(24000, (int) DB::table('play_sessions')->orderByDesc('id')->value('hourly_rate'));
        $combo = DB::table('pricing_plans')->where('price', 70000)->first();
        $this->assertSame(['18:00:00', '06:00:00'], [$combo->window_start, $combo->window_end]);
    }
}
