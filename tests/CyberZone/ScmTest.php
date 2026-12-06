<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// DatabaseTransactions only: every change is rolled back.
class ScmTest extends TestCase
{
    use DatabaseTransactions;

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

    private function ledgerMatches(): void
    {
        $this->assertSame(0, DB::table('products as p')
            ->whereRaw('p.stock_qty <> (SELECT COALESCE(SUM(quantity_change),0) FROM inventory_transactions t WHERE t.product_id = p.id)')->count());
    }

    private function grant(int $userId, string $code): void
    {
        DB::table('user_permissions')->insert(['user_id' => $userId, 'permission_id' => DB::table('permissions')->where('code', $code)->value('id'), 'granted_by' => 2]);
    }

    private function newReceipt(int $supplierId = 3): int
    {
        $this->post('/admin/purchases', ['supplier_id' => $supplierId])->assertRedirect();

        return (int) DB::table('purchase_receipts')->orderByDesc('id')->value('id');
    }

    public function test_permissions(): void
    {
        $this->login('staff1@cyberzone.test');
        $this->get('/admin/products')->assertOk()->assertSee('DR001')->assertDontSee('Add product');
        $this->get('/admin/products/new')->assertForbidden();
        $this->get('/admin/purchases')->assertForbidden();
        $this->get('/admin/stock')->assertForbidden();
        $this->get('/admin/suppliers')->assertForbidden();
        $this->login('admin@cyberzone.test');
        $this->get('/admin/products')->assertForbidden();
    }

    public function test_products_and_low_stock(): void
    {
        $this->login('manager@cyberzone.test');
        $this->get('/admin/products?low=1')->assertSee('SN003')->assertDontSee('DR001');
        $data = ['sku' => 'DR007', 'name' => 'Dasani Water 500ml', 'category_id' => 1, 'unit' => 'bottle', 'cost_price' => 4000,
                 'sale_price' => 9000, 'reorder_level' => 12, 'supplier_id' => 2, 'status' => 'Active'];
        $this->post('/admin/products', ['sku' => 'DR001'] + $data)->assertSessionHasErrors('sku');
        $this->post('/admin/products', $data + ['stock_qty' => 999])->assertRedirect('/admin/products');
        $this->assertSame(0, $this->stock('DR007')); // stock cannot be typed in
        $id = $this->pid('DR007');
        $this->post("/admin/products/{$id}", ['sale_price' => 10000] + $data)->assertSessionHasNoErrors();
        $this->assertSame(10000, (int) DB::table('products')->where('id', $id)->value('sale_price'));
        $this->post("/admin/products/{$id}", ['status' => 'Inactive'] + $data);
        $this->assertSame('Inactive', DB::table('products')->where('id', $id)->value('status'));
    }

    public function test_purchase_draft_ordered_confirmed(): void
    {
        $this->login('manager@cyberzone.test');
        $id = $this->newReceipt();
        $r = DB::table('purchase_receipts')->find($id);
        $this->assertSame('Draft', $r->status);
        $this->assertMatchesRegularExpression('/^PR\d{6}-0001$/', $r->receipt_code);

        $this->post("/admin/purchases/{$id}/order", ['expected_date' => now()->addDay()->toDateString()])->assertSessionHasErrors('receipt'); // no lines
        $this->post("/admin/purchases/{$id}/line", ['product_id' => $this->pid('SN003'), 'quantity' => 20, 'unit_cost' => 5200]);
        $this->post("/admin/purchases/{$id}/line", ['product_id' => $this->pid('NO001'), 'quantity' => 10, 'unit_cost' => 9000]);
        $this->post("/admin/purchases/{$id}/line", ['product_id' => $this->pid('SN001'), 'quantity' => 5, 'unit_cost' => 8000]);
        $this->post("/admin/purchases/{$id}/line", ['product_id' => $this->pid('SN001'), 'quantity' => 0, 'unit_cost' => 0]); // remove
        $this->post("/admin/purchases/{$id}/line", ['product_id' => $this->pid('SN003'), 'quantity' => 24, 'unit_cost' => 5200]); // update
        $this->assertSame(2, DB::table('purchase_details')->where('receipt_id', $id)->count());
        $this->assertSame(24 * 5200 + 10 * 9000, (int) DB::table('purchase_receipts')->where('id', $id)->value('total_cost'));

        $this->post("/admin/purchases/{$id}/order", ['expected_date' => now()->subDay()->toDateString()])->assertSessionHasErrors('expected_date');
        $this->post("/admin/purchases/{$id}/order", ['expected_date' => now()->addDays(2)->toDateString()])->assertSessionHasNoErrors();
        $r = DB::table('purchase_receipts')->find($id);
        $this->assertSame(['Ordered', 2], [$r->status, (int) $r->ordered_by]);
        $this->assertSame([4, 40], [$this->stock('SN003'), $this->stock('NO001')]); // ordered: stock unchanged
        $this->post("/admin/purchases/{$id}/line", ['product_id' => $this->pid('SN003'), 'quantity' => 1, 'unit_cost' => 1])->assertSessionHasErrors('receipt');

        $this->post("/admin/purchases/{$id}/confirm")->assertSessionHasNoErrors();
        $this->assertSame([28, 50], [$this->stock('SN003'), $this->stock('NO001')]);
        $this->assertSame(5200, (int) DB::table('products')->where('sku', 'SN003')->value('cost_price'));
        $this->assertSame(2, DB::table('inventory_transactions')->where('ref_type', 'PurchaseReceipt')->where('ref_id', $id)->where('txn_type', 'Import')->count());
        $this->assertSame('Confirmed', DB::table('purchase_receipts')->where('id', $id)->value('status'));
        $this->post("/admin/purchases/{$id}/confirm")->assertSessionHasErrors('receipt');
        $this->assertSame(28, $this->stock('SN003'));
        $this->get('/admin/products?low=1')->assertDontSee('SN003');
        $this->ledgerMatches();
    }

    public function test_staff_with_purchase_create_cannot_confirm(): void
    {
        $this->grant(4, 'purchase.create');
        $this->login('staff2@cyberzone.test');
        $id = $this->newReceipt(1);
        $this->post("/admin/purchases/{$id}/line", ['product_id' => $this->pid('DR001'), 'quantity' => 24, 'unit_cost' => 8000])->assertSessionHasNoErrors();
        $this->post("/admin/purchases/{$id}/order", ['expected_date' => now()->addDay()->toDateString()])->assertSessionHasNoErrors();
        $this->get("/admin/purchases/{$id}")->assertSee('A manager confirms the receipt');
        $this->post("/admin/purchases/{$id}/confirm")->assertForbidden();
        $this->assertSame(50, $this->stock('DR001'));
    }

    public function test_cancel_and_direct_receive(): void
    {
        $this->login('manager@cyberzone.test');
        $id = $this->newReceipt(2);
        $this->post("/admin/purchases/{$id}/line", ['product_id' => $this->pid('DR005'), 'quantity' => 30, 'unit_cost' => 3500]);
        $this->post("/admin/purchases/{$id}/order", ['expected_date' => now()->addDay()->toDateString()]);
        $this->post("/admin/purchases/{$id}/cancel", ['reason' => 'Supplier out of stock'])->assertSessionHasNoErrors();
        $this->post("/admin/purchases/{$id}/confirm")->assertSessionHasErrors('receipt');
        $this->assertSame(60, $this->stock('DR005'));

        // bought on the spot: Draft -> Confirmed directly
        $id2 = $this->newReceipt(2);
        $this->post("/admin/purchases/{$id2}/line", ['product_id' => $this->pid('DR005'), 'quantity' => 12, 'unit_cost' => 3600]);
        $this->post("/admin/purchases/{$id2}/confirm")->assertSessionHasNoErrors();
        $r = DB::table('purchase_receipts')->find($id2);
        $this->assertSame(['Confirmed', 2], [$r->status, (int) $r->ordered_by]);
        $this->assertSame(72, $this->stock('DR005'));
        $this->ledgerMatches();
    }

    public function test_stock_issue(): void
    {
        $this->login('manager@cyberzone.test');
        $this->get('/admin/stock')->assertOk()->assertSee('Opening stock (demo data)');
        $this->post('/admin/stock/issue', ['reason' => 'Damaged', 'qty' => []])->assertSessionHasErrors();
        $this->post('/admin/stock/issue', ['reason' => 'Other', 'qty' => [$this->pid('DR001') => 1]])->assertSessionHasErrors('note');
        $this->post('/admin/stock/issue', ['reason' => 'Expired', 'qty' => [$this->pid('SN003') => 5]])->assertSessionHasErrors('qty'); // only 4
        $this->assertSame(4, $this->stock('SN003'));
        $this->assertSame(0, DB::table('stock_issues')->count());

        $this->post('/admin/stock/issue', ['reason' => 'Damaged', 'qty' => [$this->pid('DR001') => 2, $this->pid('DR002') => 1]])->assertSessionHasNoErrors();
        $this->assertSame([48, 39], [$this->stock('DR001'), $this->stock('DR002')]);
        $issue = DB::table('stock_issues')->first();
        $this->assertSame(['Confirmed', 'Damaged', 2], [$issue->status, $issue->reason, DB::table('stock_issue_details')->where('issue_id', $issue->id)->count()]);
        $this->get('/admin/stock?product='.$this->pid('DR001'))->assertSee('Damaged ('.$issue->issue_code.')');
        $this->ledgerMatches();
    }

    public function test_categories_and_suppliers(): void
    {
        $this->login('manager@cyberzone.test');
        $this->post('/admin/categories', ['name' => 'Drinks'])->assertSessionHasErrors('name');
        $this->post('/admin/categories', ['name' => 'Gift sets'])->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('categories')->where('name', 'Combos')->exists());
        $this->post('/admin/suppliers', ['name' => 'New Supplier', 'status' => 'Active', 'email' => 'bad'])->assertSessionHasErrors('email');
        $this->post('/admin/suppliers', ['name' => 'New Supplier', 'status' => 'Active'])->assertSessionHasNoErrors();
        $sid = DB::table('suppliers')->where('name', 'New Supplier')->value('id');
        $this->post("/admin/suppliers/{$sid}", ['name' => 'New Supplier', 'status' => 'Inactive'])->assertSessionHasNoErrors();
        $this->assertSame('Inactive', DB::table('suppliers')->where('id', $sid)->value('status'));
    }
}
