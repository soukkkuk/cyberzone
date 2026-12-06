<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

// Runs on cyberzone_test. DatabaseTransactions: every change is rolled back.
class InvoiceCancelTest extends TestCase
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

    private function endedInvoice(string $pc, array $who, int $minutes, string $plan = 'Hourly', ?string $prepay = null): object
    {
        $this->login('staff1@cyberzone.test');
        $this->post('/admin/sessions', ['computer' => $pc, 'plan_type' => $plan, 'prepay_method' => $prepay] + $who)->assertSessionHasNoErrors();
        $s = DB::table('play_sessions')->orderByDesc('id')->first();
        Carbon::setTestNow(now()->addMinutes($minutes));
        $this->post("/admin/sessions/{$s->id}/end")->assertSessionHasNoErrors();
        Carbon::setTestNow(Carbon::parse(date('Y-m-d').' 10:00:00'));

        return DB::table('invoices')->where('session_id', $s->id)->first();
    }

    public function test_manager_cancels_unpaid_invoice_with_reason(): void
    {
        $inv = $this->endedInvoice('PC01', ['member' => 'CUS0002'], 30);

        // staff cannot (no wallet.adjust), and does not see the button
        $this->get("/admin/invoices/{$inv->id}")->assertDontSee('Cancel this invoice');
        $this->post("/admin/invoices/{$inv->id}/cancel", ['reason' => 'Guest left'])->assertForbidden();

        // the member is blocked by the unpaid invoice
        $this->login('customer2@cyberzone.test');
        $this->get('/my/requests')->assertSee('You have an unpaid invoice');

        $this->login('manager@cyberzone.test');
        $this->get("/admin/invoices/{$inv->id}")->assertSee('Cancel this invoice');
        $this->post("/admin/invoices/{$inv->id}/cancel", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post("/admin/invoices/{$inv->id}/cancel", ['reason' => 'Machine crashed, session not charged'])->assertSessionHas('success');
        $this->assertSame('Cancelled', DB::table('invoices')->where('id', $inv->id)->value('status'));
        $this->assertStringContainsString('Machine crashed', DB::table('audit_logs')->where('action', 'invoice.cancel')->value('detail'));

        // a cancelled invoice cannot be paid or cancelled again, and no longer blocks the member
        $this->post("/admin/invoices/{$inv->id}/pay", ['method' => 'Cash', 'amount' => 1000, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasErrors('amount');
        $this->post("/admin/invoices/{$inv->id}/cancel", ['reason' => 'Again please'])->assertSessionHas('error');
        $this->login('customer2@cyberzone.test');
        $this->get('/my/requests')->assertDontSee('You have an unpaid invoice');
        $this->login('manager@cyberzone.test');
        $this->get('/admin/invoices?status=Cancelled')->assertSee($inv->invoice_code);
    }

    public function test_invoice_with_any_payment_cannot_be_cancelled(): void
    {
        // partial cash payment
        $inv = $this->endedInvoice('PC02', ['guest_name' => 'G'], 61);
        $this->post("/admin/invoices/{$inv->id}/pay", ['method' => 'Cash', 'amount' => 5000, 'idempotency_key' => (string) Str::uuid()]);
        $this->login('manager@cyberzone.test');
        $this->get("/admin/invoices/{$inv->id}")->assertDontSee('Cancel this invoice');
        $this->post("/admin/invoices/{$inv->id}/cancel", ['reason' => 'Trying anyway'])->assertSessionHas('error');
        $this->assertSame('Unpaid', DB::table('invoices')->where('id', $inv->id)->value('status'));

        // combo prepaid + overtime
        $combo = $this->endedInvoice('PC03', ['guest_name' => 'H'], 200, 'MorningCombo', 'Cash');
        $this->login('manager@cyberzone.test');
        $this->post("/admin/invoices/{$combo->id}/cancel", ['reason' => 'Trying anyway'])->assertSessionHas('error');

        // running session (Open invoice)
        $this->login('staff1@cyberzone.test');
        $this->post('/admin/sessions', ['computer' => 'PC04', 'plan_type' => 'Hourly', 'guest_name' => 'R']);
        $open = DB::table('invoices')->where('status', 'Open')->first();
        $this->login('manager@cyberzone.test');
        $this->post("/admin/invoices/{$open->id}/cancel", ['reason' => 'Trying anyway'])->assertSessionHas('error');
        $this->assertSame('Open', DB::table('invoices')->where('id', $open->id)->value('status'));
    }
}
