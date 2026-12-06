<?php

use App\Services\ReplenishmentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// Runs on cyberzone_test. DatabaseTransactions: every change is rolled back.
class PlanningTest extends TestCase
{
    use DatabaseTransactions;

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

    private function row(string $sku): object
    {
        return app(ReplenishmentService::class)->plan()->firstWhere('sku', $sku);
    }

    /** take-away sale on a given past day (stock is deducted with that date) */
    private function saleOn(string $daysAgo, array $qtyBySku): void
    {
        Carbon::setTestNow(Carbon::parse(date('Y-m-d').' 12:00:00')->subDays((int) $daysAgo));
        $this->login('staff1@cyberzone.test');
        $qty = [];
        foreach ($qtyBySku as $sku => $q) {
            $qty[$this->pid($sku)] = $q;
        }
        $this->post('/admin/orders', ['target' => 'takeaway', 'qty' => $qty, 'method' => 'Cash'])->assertSessionHasNoErrors();
    }

    public function test_environment_is_the_test_database(): void
    {
        $this->assertSame('cyberzone_test', DB::getDatabaseName());
    }

    public function test_formula_with_combo_commitments_and_incoming(): void
    {
        // inside the 28-day window: 10 + 6 Red Bull, 3 Gamer Combos (=> 3 noodles, 3 Dasani, 3 chips) + 2 single noodles
        $this->saleOn('20', ['DR004' => 10]);
        $this->saleOn('3', ['DR004' => 6, 'CB001' => 3, 'NO001' => 2]);
        // outside the window (30 days ago): must be ignored
        $this->saleOn('30', ['DR004' => 4]);
        // today: not part of the last 28 full days
        $this->saleOn('0', ['DR004' => 1]);
        Carbon::setTestNow(Carbon::parse(date('Y-m-d').' 12:00:00'));

        // DR004: stock 24 - 21 = 3 ; used 16 ; forecast ceil(16/4) = 4 ; min 8 ; incoming 0 -> 4 + 8 - 3 = 9
        $r = $this->row('DR004');
        $this->assertSame([3, 16, 0, 4, 3, 0, 9], [$r->stock_qty, $r->used_28, $r->via_combo_28, $r->forecast, $r->available, $r->incoming, $r->suggested]);

        // NO001: used 5 (3 through combo, 2 alone) ; forecast 2 ; stock 35 -> nothing to order
        $n = $this->row('NO001');
        $this->assertSame([5, 3, 2, 2, 35, 0], [$n->used_28, $n->via_combo_28, $n->direct_28, $n->forecast, $n->stock_qty, $n->suggested]);

        // a pending web order for 2 combos is promised stock: available goes down
        $this->login('staff1@cyberzone.test');
        $this->post('/admin/sessions', ['computer' => 'PC01', 'plan_type' => 'Hourly', 'guest_name' => 'G']);
        $sid = DB::table('play_sessions')->value('id');
        $this->post('/admin/orders', ['target' => (string) $sid, 'qty' => [$this->pid('CB001') => 2, $this->pid('DR004') => 1]])->assertSessionHasNoErrors();
        $this->assertSame([3, 1, 2, 10], array_values(array_intersect_key((array) $this->row('DR004'), array_flip(['stock_qty', 'committed', 'available', 'suggested']))));
        $this->assertSame(2, $this->row('SN001')->committed);

        // an Ordered receipt is incoming and lowers the suggestion; a Draft is not
        $this->login('manager@cyberzone.test');
        $this->post('/admin/purchases', ['supplier_id' => 1]);
        $rid = DB::table('purchase_receipts')->orderByDesc('id')->value('id');
        $this->post("/admin/purchases/{$rid}/line", ['product_id' => $this->pid('DR004'), 'quantity' => 6, 'unit_cost' => 12000]);
        $this->assertSame(0, $this->row('DR004')->incoming); // still Draft
        $this->post("/admin/purchases/{$rid}/order", ['expected_date' => now()->addDay()->toDateString()]);
        $this->assertSame([6, 4], [$this->row('DR004')->incoming, $this->row('DR004')->suggested]);
    }

    public function test_page_and_create_draft_receipts(): void
    {
        $this->saleOn('5', ['SN003' => 3, 'DR003' => 8]);
        Carbon::setTestNow(Carbon::parse(date('Y-m-d').' 12:00:00'));
        $this->login('manager@cyberzone.test');
        $this->get('/admin/planning')->assertOk()->assertSee('Order quantity = MAX(0, Forecast + Minimum stock − Available − Incoming)')->assertSee('SN003');

        $sn003 = $this->row('SN003'); // stock 1, used 3, forecast 1, min 6 -> 6
        $this->assertSame(6, $sn003->suggested);
        $stockBefore = DB::table('products')->pluck('stock_qty', 'sku')->all();

        $this->post('/admin/planning/drafts', ['lines' => [$this->pid('SN003') => ['include' => 1, 'qty' => 0, 'supplier_id' => 3]]])->assertSessionHasErrors('lines');
        $this->post('/admin/planning/drafts', ['lines' => [
            $this->pid('SN003') => ['include' => 1, 'qty' => 12, 'supplier_id' => 3],   // manager changed 6 -> 12
            $this->pid('DR003') => ['include' => 1, 'qty' => 10, 'supplier_id' => 1],
            $this->pid('DR001') => ['qty' => 50, 'supplier_id' => 1],                    // not ticked
        ]])->assertSessionHas('success');

        $drafts = DB::table('purchase_receipts')->where('note', 'Created from replenishment planning')->get();
        $this->assertSame(['Draft', 'Draft'], $drafts->pluck('status')->all()); // one per supplier
        $this->assertSame(12, (int) DB::table('purchase_details')->where('product_id', $this->pid('SN003'))->value('quantity'));
        $this->assertFalse(DB::table('purchase_details')->where('product_id', $this->pid('DR001'))->exists());
        $this->assertSame($stockBefore, DB::table('products')->pluck('stock_qty', 'sku')->all()); // drafts do not change stock
        $this->get('/admin/planning')->assertSee('Open receipts');
    }

    public function test_permissions(): void
    {
        $this->login('staff1@cyberzone.test');
        $this->get('/admin/planning')->assertForbidden();
        DB::table('user_permissions')->insert(['user_id' => 3, 'permission_id' => DB::table('permissions')->where('code', 'stock.view')->value('id'), 'granted_by' => 2]);
        $this->login('staff1@cyberzone.test');
        $this->get('/admin/planning')->assertOk()->assertDontSee('Create draft purchase receipts');
        $this->post('/admin/planning/drafts', ['lines' => []])->assertForbidden();
    }
}
