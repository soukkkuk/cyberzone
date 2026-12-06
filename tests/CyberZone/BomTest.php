<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// DatabaseTransactions only: every change is rolled back.
class BomTest extends TestCase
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

    private function stocks(): array
    {
        return array_map('intval', DB::table('products')->whereIn('sku', ['NO001', 'DR005', 'SN001', 'CB001'])->orderBy('sku')->pluck('stock_qty', 'sku')->all());
    }

    private function ledgerMatches(): void
    {
        $this->assertSame(0, DB::table('products as p')
            ->whereRaw('p.stock_qty <> (SELECT COALESCE(SUM(quantity_change),0) FROM inventory_transactions t WHERE t.product_id = p.id)')->count());
    }

    private function playing(string $pc, string $member): object
    {
        $this->login('staff1@cyberzone.test');
        $this->post('/admin/sessions', ['computer' => $pc, 'plan_type' => 'Hourly', 'member' => $member])->assertSessionHasNoErrors();

        return DB::table('play_sessions')->orderByDesc('id')->first();
    }

    public function test_menu_and_admin_show_combo(): void
    {
        $this->playing('PC01', 'CUS0001');
        $this->login('customer1@cyberzone.test');
        $this->get('/my/orders')->assertSee('Gamer Combo')->assertSee('35,000')->assertSee('Dasani Water 500ml')->assertDontSee('Mineral Water');
        $this->login('manager@cyberzone.test');
        $this->get('/admin/products')->assertSee('Combo · BOM')->assertSee('can make 40');
        $this->get('/admin/products/'.$this->pid('CB001').'/edit')->assertSee('Recipe (BOM)')->assertSee('NO001')->assertSee('41,000');
    }

    public function test_selling_combo_deducts_components(): void
    {
        $s = $this->playing('PC02', 'CUS0004');
        $this->login('customer4@cyberzone.test');
        $this->post('/my/orders', ['qty' => [$this->pid('CB001') => 2, $this->pid('NO001') => 1]])->assertSessionHasNoErrors();
        $order = DB::table('orders')->first();
        $this->assertSame(2 * 35000 + 18000, (int) $order->total_amount);

        $this->login('staff1@cyberzone.test');
        $this->post("/admin/orders/{$order->id}/confirm")->assertSessionHasNoErrors();
        $this->assertSame(['CB001' => 0, 'DR005' => 60, 'NO001' => 40, 'SN001' => 40], $this->stocks()); // nothing yet
        $this->post("/admin/orders/{$order->id}/complete")->assertSessionHasNoErrors();
        $this->assertSame(['CB001' => 0, 'DR005' => 58, 'NO001' => 37, 'SN001' => 38], $this->stocks());
        $moves = DB::table('inventory_transactions')->where('ref_type', 'Order')->where('ref_id', $order->id)->get();
        $this->assertSame(4, $moves->count()); // 3 components of the combo + the single noodle
        $this->assertSame(0, $moves->where('product_id', $this->pid('CB001'))->count());
        $this->assertSame(-3, (int) $moves->where('product_id', $this->pid('NO001'))->sum('quantity_change'));
        $this->ledgerMatches();

        Carbon::setTestNow(now()->addMinutes(60));
        $this->post("/admin/sessions/{$s->id}/end")->assertSessionHasNoErrors();
        $this->assertSame(88000, (int) DB::table('invoices')->where('session_id', $s->id)->value('product_amount'));
    }

    public function test_component_shortage_blocks_combo(): void
    {
        $this->login('manager@cyberzone.test');
        // leave only 1 bag of chips
        $this->post('/admin/stock/issue', ['reason' => 'Damaged', 'qty' => [$this->pid('SN001') => 39]])->assertSessionHasNoErrors();
        $this->get('/admin/products')->assertSee('can make 1');

        $this->playing('PC03', 'CUS0006');
        $this->login('customer6@cyberzone.test');
        $this->post('/my/orders', ['qty' => [$this->pid('CB001') => 2]])->assertSessionHasErrors(['items' => 'Not enough stock: Potato Chips 54g (have 1, need 2).']);
        $this->post('/my/orders', ['qty' => [$this->pid('CB001') => 1, $this->pid('SN001') => 1]])->assertSessionHasErrors('items'); // combo + single chips = 2
        $this->post('/my/orders', ['qty' => [$this->pid('CB001') => 1]])->assertSessionHasNoErrors();
        $order = DB::table('orders')->first();

        // the last chips are sold at the counter before the combo is confirmed
        $this->login('staff1@cyberzone.test');
        $this->post('/admin/orders', ['target' => 'takeaway', 'qty' => [$this->pid('SN001') => 1], 'method' => 'Cash'])->assertSessionHasNoErrors();
        $this->post("/admin/orders/{$order->id}/confirm")->assertSessionHasErrors('order');
        $this->post("/admin/orders/{$order->id}/complete")->assertSessionHasErrors('order');

        // cancel: nothing to give back because nothing was deducted
        $before = $this->stocks();
        $this->post("/admin/orders/{$order->id}/cancel", ['reason' => 'No chips left']);
        $this->assertSame($before, $this->stocks());
        $this->ledgerMatches();
    }

    public function test_take_away_combo(): void
    {
        $this->login('staff1@cyberzone.test');
        $this->post('/admin/orders', ['target' => 'takeaway', 'qty' => [$this->pid('CB001') => 1], 'method' => 'Cash'])->assertSessionHasNoErrors();
        $this->assertSame(['CB001' => 0, 'DR005' => 59, 'NO001' => 39, 'SN001' => 39], $this->stocks());
        $inv = DB::table('invoices')->whereNotNull('order_id')->first();
        $this->assertSame(['Paid', 35000], [$inv->status, (int) $inv->total_amount]);
    }

    public function test_manager_builds_a_new_combo(): void
    {
        $this->login('manager@cyberzone.test');
        $this->post('/admin/products', ['product_kind' => 'Combo', 'sku' => 'CB002', 'name' => 'Energy Combo', 'category_id' => DB::table('categories')->where('name', 'Combos')->value('id'),
            'unit' => 'set', 'cost_price' => 0, 'sale_price' => 30000, 'reorder_level' => 0, 'status' => 'Active'])->assertSessionHasNoErrors();
        $id = $this->pid('CB002');
        $this->assertSame(['Combo', 0], [DB::table('products')->where('id', $id)->value('product_kind'), (int) DB::table('products')->where('id', $id)->value('stock_qty')]);

        // no recipe yet -> cannot be sold
        $this->login('staff1@cyberzone.test');
        $this->post('/admin/orders', ['target' => 'takeaway', 'qty' => [$id => 1], 'method' => 'Cash'])->assertSessionHasErrors('items');

        $this->login('manager@cyberzone.test');
        $this->post("/admin/products/{$id}/components", ['component_id' => $this->pid('CB001'), 'quantity' => 1])->assertSessionHasErrors('component_id'); // combo in combo
        $this->post("/admin/products/{$id}/components", ['component_id' => $this->pid('DR004'), 'quantity' => 2])->assertSessionHasNoErrors();
        $this->post("/admin/products/{$id}/components", ['component_id' => $this->pid('SN002'), 'quantity' => 1])->assertSessionHasNoErrors();
        $this->post("/admin/products/{$id}/components", ['component_id' => $this->pid('SN002'), 'quantity' => 0])->assertSessionHasNoErrors(); // remove
        $this->assertSame(1, DB::table('product_components')->where('combo_id', $id)->count());
        $this->assertSame(24000, (int) DB::table('products')->where('id', $id)->value('cost_price')); // 2 x 12,000
        $this->get('/admin/products')->assertSee('can make 12'); // Red Bull 24 / 2

        $this->login('staff1@cyberzone.test');
        $this->post('/admin/orders', ['target' => 'takeaway', 'qty' => [$id => 1], 'method' => 'Cash'])->assertSessionHasNoErrors();
        $this->assertSame(22, (int) DB::table('products')->where('sku', 'DR004')->value('stock_qty'));
    }

    public function test_combo_kept_out_of_purchasing_and_stock(): void
    {
        $this->login('manager@cyberzone.test');
        $this->post('/admin/purchases', ['supplier_id' => 3]);
        $rid = DB::table('purchase_receipts')->value('id');
        $this->get("/admin/purchases/{$rid}")->assertDontSee('CB001');
        $this->post("/admin/purchases/{$rid}/line", ['product_id' => $this->pid('CB001'), 'quantity' => 5, 'unit_cost' => 1])->assertSessionHasErrors('product_id');
        $this->post('/admin/stock/issue', ['reason' => 'Damaged', 'qty' => [$this->pid('CB001') => 1]])->assertSessionHasErrors('qty');
        $this->get('/admin/stock')->assertDontSee('CB001');
    }
}
