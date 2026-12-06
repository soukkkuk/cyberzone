<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// DatabaseTransactions only: every change is rolled back.
class OrderFlowTest extends TestCase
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

    private function pid(string $sku): int
    {
        return (int) DB::table('products')->where('sku', $sku)->value('id');
    }

    private function stock(string $sku): int
    {
        return (int) DB::table('products')->where('sku', $sku)->value('stock_qty');
    }

    private function openPlay(string $pc, string $member): object
    {
        $this->login('staff1@cyberzone.test');
        $this->post('/admin/sessions', ['computer' => $pc, 'plan_type' => 'Hourly', 'member' => $member])->assertSessionHasNoErrors();

        return DB::table('play_sessions')->orderByDesc('id')->first();
    }

    private function ledgerMatches(): void
    {
        $bad = DB::table('products as p')->whereRaw('p.stock_qty <> (SELECT COALESCE(SUM(quantity_change),0) FROM inventory_transactions t WHERE t.product_id = p.id)')->count();
        $this->assertSame(0, $bad, 'stock must equal ledger sum');
    }

    public function test_customer_without_session_cannot_order(): void
    {
        $this->login('customer1@cyberzone.test');
        $this->get('/my/orders')->assertOk()->assertSee('You are not playing right now');
        $this->post('/my/orders', ['qty' => [$this->pid('DR001') => 1]])->assertSessionHasErrors('items');
        $this->assertSame(0, DB::table('orders')->count());
    }

    public function test_full_web_order_flow_and_session_end_block(): void
    {
        $s = $this->openPlay('PC03', 'CUS0004'); // Gold 5%

        $this->login('customer4@cyberzone.test');
        $this->get('/my/orders')->assertOk()->assertSee('Delivered to')->assertSee('PC03')->assertSee('Coca-Cola');
        $this->post('/my/orders', ['qty' => [$this->pid('DR001') => 2, $this->pid('NO001') => 1, $this->pid('SN001') => 0], 'note' => 'No ice'])
            ->assertSessionHasNoErrors()->assertRedirect('/my/orders');
        $order = DB::table('orders')->first();
        $this->assertSame(['Website', 'Pending', 42000, (int) $s->id, 4], [$order->channel, $order->status, (int) $order->total_amount, (int) $order->session_id, (int) $order->customer_id]);
        $this->assertSame(2, DB::table('order_details')->where('order_id', $order->id)->count());
        $this->assertSame(50, $this->stock('DR001')); // not deducted yet

        // staff cannot end the session while the order is open
        $this->login('staff1@cyberzone.test');
        $this->get("/admin/sessions/{$s->id}/end")->assertSee('Food orders not finished')->assertSee($order->order_code)->assertDontSee('Confirm end session');
        $this->post("/admin/sessions/{$s->id}/end")->assertSessionHasErrors('session');
        $this->assertSame('Active', DB::table('play_sessions')->where('id', $s->id)->value('status'));

        $this->get('/admin/orders')->assertOk()->assertSee('PC03')->assertSee('No ice');
        $this->post("/admin/orders/{$order->id}/confirm")->assertSessionHasNoErrors();
        $this->assertSame('Confirmed', DB::table('orders')->where('id', $order->id)->value('status'));
        $this->post("/admin/orders/{$order->id}/complete")->assertSessionHasNoErrors();
        $o = DB::table('orders')->where('id', $order->id)->first();
        $this->assertSame(['Completed', 3], [$o->status, (int) $o->completed_by]);
        $this->assertSame([48, 39], [$this->stock('DR001'), $this->stock('NO001')]);
        $this->assertSame(2, DB::table('inventory_transactions')->where('ref_type', 'Order')->where('ref_id', $order->id)->where('txn_type', 'Export')->count());
        $this->ledgerMatches();

        // BR08: completed order cannot be cancelled or confirmed again
        $this->post("/admin/orders/{$order->id}/cancel", ['reason' => 'x'])->assertSessionHas('error');
        $this->post("/admin/orders/{$order->id}/complete")->assertSessionHasErrors('order');
        $this->assertSame(48, $this->stock('DR001'));

        // now the session can end; food is on the invoice, discount only on play time
        Carbon::setTestNow(now()->addMinutes(60));
        $this->post("/admin/sessions/{$s->id}/end")->assertSessionHasNoErrors();
        $inv = DB::table('invoices')->where('session_id', $s->id)->first();
        $this->assertSame([20000, 42000, 1000, 61000], [(int) $inv->play_amount, (int) $inv->product_amount, (int) $inv->discount_amount, (int) $inv->total_amount]);
    }

    public function test_cancel_rules(): void
    {
        $s = $this->openPlay('PC04', 'CUS0006');
        $this->login('customer6@cyberzone.test');
        $this->post('/my/orders', ['qty' => [$this->pid('DR002') => 1]]);
        $this->post('/my/orders', ['qty' => [$this->pid('DR003') => 1]]);
        [$o1, $o2] = DB::table('orders')->orderBy('id')->pluck('id')->all();

        // another customer cannot cancel it
        $this->openPlay('PC05', 'CUS0001');
        $this->login('customer1@cyberzone.test');
        $this->post("/my/orders/{$o1}/cancel")->assertSessionHas('error');

        $this->login('customer6@cyberzone.test');
        $this->post("/my/orders/{$o1}/cancel")->assertSessionHas('success', 'Order cancelled.');
        $this->assertSame(['Cancelled', 'Cancelled by customer'], array_values((array) DB::table('orders')->where('id', $o1)->first(['status', 'cancel_reason'])));

        // once confirmed, customer cannot cancel; staff can, with a reason
        $this->login('staff1@cyberzone.test');
        $this->post("/admin/orders/{$o2}/confirm");
        $this->login('customer6@cyberzone.test');
        $this->post("/my/orders/{$o2}/cancel")->assertSessionHas('error');
        $this->login('staff1@cyberzone.test');
        $this->post("/admin/orders/{$o2}/cancel", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post("/admin/orders/{$o2}/cancel", ['reason' => 'Out of ice'])->assertSessionHas('success');
        $this->assertSame([40, 30], [$this->stock('DR002'), $this->stock('DR003')]); // nothing deducted
        $this->post("/admin/sessions/{$s->id}/end")->assertSessionHasNoErrors();
    }

    public function test_stock_checks(): void
    {
        $this->openPlay('PC06', 'CUS0002');
        $this->login('customer2@cyberzone.test');
        // SN003 has 4 in stock
        $this->post('/my/orders', ['qty' => [$this->pid('SN003') => 5]])->assertSessionHasErrors('items');
        $this->post('/my/orders', ['qty' => [$this->pid('SN003') => 21]])->assertSessionHasErrors('items');
        $this->post('/my/orders', ['qty' => [$this->pid('SN003') => 4]])->assertSessionHasNoErrors();
        $order = DB::table('orders')->first();

        // meanwhile 1 is sold at the counter
        $this->login('staff1@cyberzone.test');
        $this->post('/admin/orders', ['target' => 'takeaway', 'qty' => [$this->pid('SN003') => 1], 'method' => 'Cash'])->assertSessionHasNoErrors();
        $this->assertSame(3, $this->stock('SN003'));

        $this->post("/admin/orders/{$order->id}/confirm")->assertSessionHasErrors(['order']);
        $this->post("/admin/orders/{$order->id}/complete")->assertSessionHasErrors(['order']);
        $this->assertSame(['Pending', 3], [DB::table('orders')->where('id', $order->id)->value('status'), $this->stock('SN003')]);
        $this->ledgerMatches();
    }

    public function test_take_away_cash_and_wallet(): void
    {
        $this->login('staff1@cyberzone.test');
        $this->get('/admin/orders/new')->assertOk()->assertSee('Take-away (pay now)');
        $this->post('/admin/orders', ['target' => 'takeaway', 'qty' => []])->assertSessionHasErrors();

        $this->post('/admin/orders', ['target' => 'takeaway', 'qty' => [$this->pid('DR004') => 1], 'method' => 'Cash'])->assertSessionHasNoErrors();
        $inv = DB::table('invoices')->whereNotNull('order_id')->orderByDesc('id')->first();
        $this->assertSame(['Paid', 20000, 20000], [$inv->status, (int) $inv->total_amount, (int) $inv->paid_amount]);
        $this->assertSame('Completed', DB::table('orders')->where('id', $inv->order_id)->value('status'));
        $this->assertSame(23, $this->stock('DR004'));

        // wallet: needs member and right PIN
        $this->post('/admin/orders', ['target' => 'takeaway', 'qty' => [$this->pid('DR005') => 2], 'method' => 'Wallet', 'pin' => '123456'])->assertSessionHasErrors('method');
        $this->post('/admin/orders', ['target' => 'takeaway', 'qty' => [$this->pid('DR005') => 2], 'method' => 'Wallet', 'member' => 'CUS0001', 'pin' => '000000'])->assertSessionHasErrors('pin');
        $this->assertSame(60, $this->stock('DR005'));
        $this->post('/admin/orders', ['target' => 'takeaway', 'qty' => [$this->pid('DR005') => 2], 'method' => 'Wallet', 'member' => 'CUS0001', 'pin' => '123456'])->assertSessionHasNoErrors();
        $this->assertSame(58, $this->stock('DR005'));
        $this->assertSame(184000, (int) DB::table('wallets')->where('customer_id', 1)->value('balance'));
        $this->ledgerMatches();
    }

    public function test_counter_order_for_guest_session(): void
    {
        $this->login('staff1@cyberzone.test');
        $this->post('/admin/sessions', ['computer' => 'PC10', 'plan_type' => 'Hourly', 'guest_name' => 'Walk In']);
        $s = DB::table('play_sessions')->orderByDesc('id')->first();
        $this->post('/admin/orders', ['target' => (string) $s->id, 'qty' => [$this->pid('NO002') => 1]])->assertSessionHasNoErrors();
        $order = DB::table('orders')->first();
        $this->assertSame(['Counter', (int) $s->id, null], [$order->channel, (int) $order->session_id, $order->customer_id]);
        $this->post("/admin/orders/{$order->id}/complete");
        Carbon::setTestNow(now()->addMinutes(30));
        $this->post("/admin/sessions/{$s->id}/end")->assertSessionHasNoErrors();
        $inv = DB::table('invoices')->where('session_id', $s->id)->first();
        $this->assertSame([10000, 20000, 30000], [(int) $inv->play_amount, (int) $inv->product_amount, (int) $inv->total_amount]);
    }

    public function test_access(): void
    {
        $this->login('customer1@cyberzone.test');
        $this->get('/admin/orders')->assertForbidden();
        $this->login('admin@cyberzone.test');
        $this->get('/admin/orders')->assertForbidden();
        $this->get('/my/orders')->assertForbidden();
    }
}
