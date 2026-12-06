<?php

use App\Services\PromotionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// Runs on cyberzone_test. DatabaseTransactions: every change is rolled back.
class PeopleMarketingTest extends TestCase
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

    private function promo(array $over = []): int
    {
        $this->login('manager@cyberzone.test');
        $data = $over + ['code' => 'save10', 'name' => 'Ten percent', 'discount_type' => 'Percent', 'discount_value' => 10, 'applies_to' => 'All',
            'min_amount' => 20000, 'start_date' => today()->toDateString(), 'end_date' => today()->addDays(7)->toDateString(), 'is_active' => '1'];
        $this->post('/admin/promotions', $data)->assertSessionHasNoErrors();

        return (int) DB::table('promotions')->where('code', strtoupper($data['code']))->value('id');
    }

    /** staff opens + ends a session; returns the invoice */
    private function invoice(string $pc, array $who, int $minutes, string $plan = 'Hourly', ?string $prepay = null): object
    {
        $this->login('staff1@cyberzone.test');
        $this->post('/admin/sessions', ['computer' => $pc, 'plan_type' => $plan, 'prepay_method' => $prepay] + $who)->assertSessionHasNoErrors();
        $s = DB::table('play_sessions')->orderByDesc('id')->first();
        Carbon::setTestNow(now()->addMinutes($minutes));
        $this->post("/admin/sessions/{$s->id}/end")->assertSessionHasNoErrors();
        Carbon::setTestNow(Carbon::parse(date('Y-m-d').' 10:00:00'));

        return DB::table('invoices')->where('session_id', $s->id)->first();
    }

    private function inv(int $id): object
    {
        return DB::table('invoices')->find($id);
    }

    public function test_employee_and_contracts(): void
    {
        $this->login('staff1@cyberzone.test');
        $this->get('/admin/employees')->assertForbidden();

        $this->login('manager@cyberzone.test');
        $this->get('/admin/employees')->assertOk()->assertSee('EMP006')->assertSee('CT-2025-001');
        $base = ['full_name' => 'New Staff', 'gender' => 'Female', 'birth_date' => '2004-05-05', 'phone' => '0901999999',
            'department_id' => 2, 'position_id' => 2, 'start_date' => today()->toDateString(), 'status' => 'Working'];
        $this->post('/admin/employees', ['birth_date' => today()->subYears(10)->toDateString()] + $base)->assertSessionHasErrors('birth_date');
        $this->post('/admin/employees', ['phone' => '12345'] + $base)->assertSessionHasErrors('phone');
        $this->post('/admin/employees', ['user_id' => 3] + $base)->assertSessionHasErrors('user_id'); // already linked to EMP002
        $this->post('/admin/employees', $base)->assertSessionHasNoErrors();
        $e = DB::table('employees')->where('phone', '0901999999')->first();
        $this->assertSame('EMP007', $e->employee_code);
        $this->get("/admin/employees/{$e->id}")->assertSee('No contracts.');

        // contracts
        $this->post("/admin/employees/{$e->id}/contracts", ['contract_type' => 'Fixed-term', 'start_date' => today()->toDateString(), 'pay_type' => 'Hourly', 'monthly_allowance' => 200000])
            ->assertSessionHasErrors('end_date');
        $this->post("/admin/employees/{$e->id}/contracts", ['contract_type' => 'Probation', 'start_date' => today()->toDateString(), 'end_date' => today()->addMonths(2)->toDateString(),
            'pay_type' => 'Hourly', 'monthly_salary' => 999, 'monthly_allowance' => 0])->assertSessionHasNoErrors();
        $c1 = DB::table('contracts')->where('employee_id', $e->id)->first();
        $this->assertSame(['Active', null], [$c1->status, $c1->monthly_salary]); // hourly ignores salary
        $this->assertMatchesRegularExpression('/^CT-\d{4}-\d{3}$/', $c1->contract_no);

        $this->post("/admin/employees/{$e->id}/contracts", ['contract_type' => 'Indefinite', 'start_date' => today()->toDateString(), 'pay_type' => 'Monthly', 'monthly_allowance' => 0])
            ->assertSessionHasErrors('monthly_salary');
        $this->post("/admin/employees/{$e->id}/contracts", ['contract_type' => 'Indefinite', 'start_date' => today()->toDateString(), 'pay_type' => 'Monthly',
            'monthly_salary' => 9000000, 'monthly_allowance' => 300000])->assertSessionHasNoErrors();
        $this->assertSame(['Expired', 'Active'], DB::table('contracts')->where('employee_id', $e->id)->orderBy('id')->pluck('status')->all());
        $c2 = DB::table('contracts')->where('employee_id', $e->id)->where('status', 'Active')->first();
        $this->post("/admin/contracts/{$c2->id}/end", ['status' => 'Terminated'])->assertSessionHas('success');
        $this->assertSame(0, DB::table('contracts')->where('employee_id', $e->id)->where('status', 'Active')->count());

        // resign; department lookup
        $this->post("/admin/employees/{$e->id}", ['status' => 'Resigned'] + $base)->assertSessionHasNoErrors();
        $this->get('/admin/employees')->assertDontSee('EMP007');
        $this->get('/admin/employees?all=1')->assertSee('EMP007');
        $this->post('/admin/lookups/departments', ['name' => 'Kitchen'])->assertSessionHasNoErrors();
        $this->post('/admin/lookups/departments', ['name' => 'Kitchen'])->assertSessionHasErrors('name');
    }

    public function test_promotion_management(): void
    {
        $this->login('manager@cyberzone.test');
        $this->get('/admin/promotions')->assertOk()->assertSee('NEWYEAR5');
        $ok = ['code' => 'BIG', 'name' => 'x', 'discount_type' => 'Percent', 'discount_value' => 150, 'applies_to' => 'All', 'min_amount' => 0,
            'start_date' => today()->toDateString(), 'end_date' => today()->toDateString(), 'is_active' => '1'];
        $this->post('/admin/promotions', $ok)->assertSessionHasErrors('discount_value');
        $this->post('/admin/promotions', ['code' => 'NEWYEAR5'] + $ok)->assertSessionHasErrors('code');
        $this->post('/admin/promotions', ['discount_value' => 50, 'end_date' => today()->subDay()->toDateString()] + $ok)->assertSessionHasErrors('end_date');
        $this->login('staff1@cyberzone.test');
        $this->get('/admin/promotions')->assertForbidden();
    }

    public function test_staff_applies_code(): void
    {
        $promoId = $this->promo();
        $inv = $this->invoice('PC01', ['guest_name' => 'G'], 61); // 25,000
        $this->post("/admin/invoices/{$inv->id}/promo", ['promo_code' => 'NOPE'])->assertSessionHasErrors('promo_code');
        $this->post("/admin/invoices/{$inv->id}/promo", ['promo_code' => 'NEWYEAR5'])->assertSessionHasErrors(['promo_code' => 'This code is valid from 2026-12-25 to 2027-01-05.']);
        $this->post("/admin/invoices/{$inv->id}/promo", ['promo_code' => 'save10'])->assertSessionHas('success', 'Code applied: −2,500 VND.');
        $i = $this->inv($inv->id);
        $this->assertSame([$promoId, 2500, 22500], [(int) $i->promotion_id, (int) $i->discount_amount, (int) $i->total_amount]);
        $this->post("/admin/invoices/{$inv->id}/promo", ['promo_code' => 'SAVE10'])->assertSessionHasErrors('promo_code'); // one per invoice
        $this->get("/admin/invoices/{$inv->id}")->assertSee('Promotion')->assertSee('SAVE10')->assertSee('22,500');

        // too small: 15 minutes = 5,000 < min 20,000
        $small = $this->invoice('PC02', ['guest_name' => 'H'], 15);
        $this->post("/admin/invoices/{$small->id}/promo", ['promo_code' => 'SAVE10'])->assertSessionHasErrors('promo_code');

        // paid invoice cannot take a code
        $this->post("/admin/invoices/{$inv->id}/pay", ['method' => 'Cash', 'amount' => 22500, 'idempotency_key' => (string) \Illuminate\Support\Str::uuid()]);
        $this->post("/admin/invoices/{$inv->id}/promo", ['promo_code' => 'SAVE10'])->assertSessionHasErrors('promo_code');
    }

    public function test_member_discount_plus_play_code_and_report(): void
    {
        $promoId = $this->promo(['code' => 'PLAY10', 'applies_to' => 'Play', 'min_amount' => 0]);
        // customer 6 Silver 3%, STREAM 60 min: play 27,000, member -810 ; code 10% of 26,190 = 2,619
        $inv = $this->invoice('PC21', ['member' => 'CUS0006'], 60);
        $this->assertSame(810, (int) $inv->discount_amount);

        // the customer applies the code on the website; others cannot
        $this->login('customer1@cyberzone.test');
        $this->post("/my/history/{$inv->id}/promo", ['promo_code' => 'PLAY10'])->assertNotFound();
        $this->login('customer6@cyberzone.test');
        $this->get("/my/history/{$inv->id}")->assertSee('Promotion code');
        $this->post("/my/history/{$inv->id}/promo", ['promo_code' => 'play10'])->assertSessionHas('success', 'Code applied: −2,619 VND.');
        $i = $this->inv($inv->id);
        $this->assertSame([3429, 23571], [(int) $i->discount_amount, (int) $i->total_amount]);
        $this->post("/my/history/{$inv->id}/pay", ['pin' => '123456', 'idempotency_key' => (string) \Illuminate\Support\Str::uuid()])->assertSessionHasNoErrors();
        $this->assertSame(500000 - 23571, (int) DB::table('wallets')->where('customer_id', 6)->value('balance'));

        $row = app(PromotionService::class)->effectiveness()->firstWhere('id', $promoId);
        $this->assertSame([1, 1, 2619, 23571], [$row->used, $row->paid, $row->discount_given, $row->revenue]);
        $this->login('manager@cyberzone.test');
        $this->get('/admin/promotions')->assertSee('2,619')->assertSee('23,571');

        // used code: discount rules are locked
        $this->post("/admin/promotions/{$promoId}", ['name' => 'Renamed', 'end_date' => today()->addDays(30)->toDateString(), 'is_active' => '1', 'discount_value' => 90]);
        $p = DB::table('promotions')->find($promoId);
        $this->assertSame(['Renamed', 10], [$p->name, (int) $p->discount_value]);
    }

    public function test_code_cannot_go_below_prepaid_combo(): void
    {
        $this->promo(['code' => 'MINUS20K', 'discount_type' => 'Fixed', 'discount_value' => 20000, 'applies_to' => 'Play', 'min_amount' => 0]);
        Carbon::setTestNow(Carbon::parse(date('Y-m-d').' 10:00:00'));
        // A&R morning combo 40,000 prepaid + 20 min overtime (10,000) = 50,000, 40,000 already paid
        $this->login('staff1@cyberzone.test');
        $this->post('/admin/sessions', ['computer' => 'PC05', 'plan_type' => 'MorningCombo', 'guest_name' => 'C', 'prepay_method' => 'Cash'])->assertSessionHasNoErrors();
        $s = DB::table('play_sessions')->orderByDesc('id')->first();
        Carbon::setTestNow(now()->addMinutes(200));
        $this->post("/admin/sessions/{$s->id}/end");
        $inv = DB::table('invoices')->where('session_id', $s->id)->first();
        $this->assertSame([50000, 40000, 'Unpaid'], [(int) $inv->total_amount, (int) $inv->paid_amount, $inv->status]);
        $this->post("/admin/invoices/{$inv->id}/promo", ['promo_code' => 'MINUS20K'])->assertSessionHasErrors('promo_code');
        $this->assertNull($this->inv($inv->id)->promotion_id);

        // a 10,000 code makes the prepaid combo cover everything -> Paid at once
        $this->promo(['code' => 'MINUS10K', 'discount_type' => 'Fixed', 'discount_value' => 10000, 'applies_to' => 'Play', 'min_amount' => 0]);
        $this->login('staff1@cyberzone.test');
        $this->post("/admin/invoices/{$inv->id}/promo", ['promo_code' => 'MINUS10K'])->assertSessionHasNoErrors();
        $i = $this->inv($inv->id);
        $this->assertSame(['Paid', 40000, 40000], [$i->status, (int) $i->total_amount, (int) $i->paid_amount]);
        $this->assertNotNull($i->paid_at);
    }
}
