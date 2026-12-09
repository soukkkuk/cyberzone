<?php

use App\Services\CheckinCodeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// Runs on cyberzone_test. DatabaseTransactions: every change is rolled back.
class ReservationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('10:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function at(string $hm, int $plusDays = 0): void
    {
        Carbon::setTestNow(Carbon::parse(date('Y-m-d').' '.$hm.':00')->addDays($plusDays));
    }

    private function login(string $email): void
    {
        $this->post('/logout');
        $this->post('/login', ['email' => $email, 'password' => 'Cyber@123'])->assertRedirect();
    }

    private function pc(string $code): int
    {
        return (int) DB::table('computers')->where('code', $code)->value('id');
    }

    private function book(string $pc, string $from, int $hours = 2)
    {
        return $this->post('/my/reservations', ['computer_id' => $this->pc($pc), 'reserved_from' => $from, 'hours' => $hours]);
    }

    private function today(string $hm): string
    {
        return date('Y-m-d').'T'.$hm;
    }

    public function test_booking_rules(): void
    {
        $this->login('customer1@cyberzone.test');
        $this->get('/my/reservations')->assertOk()->assertSee('Book a machine in advance');
        $this->book('PC05', $this->today('10:30'))->assertSessionHasErrors('reserved_from');            // < 1 hour ahead
        $this->book('PC05', now()->addDays(4)->format('Y-m-d\T').'12:00')->assertSessionHasErrors('reserved_from'); // > 3 days
        $this->book('PC05', $this->today('14:10'))->assertSessionHasErrors('reserved_from');            // not :00/:15/:30/:45
        $this->book('PC05', $this->today('14:00'), 6)->assertSessionHasErrors('hours');
        $this->book('PC05', $this->today('14:00'), 2)->assertSessionHasNoErrors();
        $r = DB::table('reservations')->first();
        $this->assertSame(['Booked', date('Y-m-d').' 14:00:00', date('Y-m-d').' 16:00:00'], [$r->status, $r->reserved_from, $r->reserved_to]);
        $this->assertSame('Available', DB::table('computers')->where('code', 'PC05')->value('status')); // a booking does not change the PC status
        $this->book('PC06', $this->today('18:00'))->assertSessionHasErrors('reservation'); // only one active booking

        // overlap (incl. the 30-minute hold) for another member
        $this->login('customer2@cyberzone.test');
        $this->book('PC05', $this->today('15:30'))->assertSessionHasErrors('reserved_from');
        $this->book('PC05', $this->today('16:15'))->assertSessionHasErrors('reserved_from'); // 15:45 hold < 16:00 end
        $this->book('PC05', $this->today('16:30'))->assertSessionHasNoErrors();

        // cancel
        $this->login('customer1@cyberzone.test');
        $this->post("/my/reservations/{$r->id}/cancel")->assertSessionHas('success');
        $this->assertSame('Cancelled', DB::table('reservations')->where('id', $r->id)->value('status'));
        $this->post("/my/reservations/{$r->id}/cancel")->assertSessionHas('error');
    }

    public function test_machine_is_held_then_member_starts(): void
    {
        $this->login('customer4@cyberzone.test');
        $this->book('PC07', $this->today('14:00'))->assertSessionHasNoErrors();
        $rid = DB::table('reservations')->value('id');

        // 13:20: not held yet -> a walk-in can still be started (staff sees the warning on the floor)
        $this->at('13:20');
        $this->login('staff1@cyberzone.test');
        $this->get('/admin/sessions')->assertSee('Booked '.date('d/m').' 14:00');
        $this->get("/admin/sessions/open?reservation={$rid}")->assertOk();
        $this->post('/admin/sessions', ['computer' => 'PC07', 'plan_type' => 'Hourly', 'reservation_id' => $rid])->assertSessionHasErrors('session'); // too early

        // 13:35: held -> nobody else can start or request PC07
        $this->at('13:35');
        $this->post('/admin/sessions', ['computer' => 'PC07', 'plan_type' => 'Hourly', 'guest_name' => 'Walk in'])->assertSessionHasErrors('computer');
        $this->get('/admin/sessions/open?computer=PC07')->assertSee('Held for the booking');
        $this->login('customer2@cyberzone.test');
        $this->post('/my/requests', ['computer' => 'PC07', 'plan_type' => 'Hourly', 'checkin_code' => app(CheckinCodeService::class)->today()])->assertSessionHasErrors('request');

        // the member arrives at 14:05 -> staff starts from the booking
        $this->at('14:05');
        $this->login('staff1@cyberzone.test');
        $this->get('/admin/reservations')->assertSee('Member arrived');
        $this->post('/admin/sessions', ['computer' => 'PC07', 'plan_type' => 'Hourly', 'reservation_id' => $rid])->assertSessionHasNoErrors();
        $s = DB::table('play_sessions')->orderByDesc('id')->first();
        $this->assertSame([4, 5], [(int) $s->customer_id, (int) $s->discount_percent]); // the booking's member and tier
        $this->assertSame('Used', DB::table('reservations')->where('id', $rid)->value('status'));
        $this->post('/admin/sessions', ['computer' => 'PC07', 'plan_type' => 'Hourly', 'reservation_id' => $rid])->assertSessionHasErrors();
    }

    public function test_no_show_and_penalty(): void
    {
        $this->login('customer3@cyberzone.test');
        $this->book('PC08', $this->today('12:00'))->assertSessionHasNoErrors();

        // 12:16 -> NoShow, machine free again for others
        $this->at('12:16');
        $this->login('staff1@cyberzone.test');
        $this->post('/admin/sessions', ['computer' => 'PC08', 'plan_type' => 'Hourly', 'guest_name' => 'Next'])->assertSessionHasNoErrors();
        $this->assertSame('NoShow', DB::table('reservations')->value('status'));

        // second NoShow -> blocked for 7 days
        $this->login('customer3@cyberzone.test');
        $this->get('/my/reservations')->assertSee('Missed');
        $this->book('PC09', $this->today('14:00'))->assertSessionHasNoErrors();
        $this->at('14:20');
        $this->artisan('cz:expire-bookings')->expectsOutput('1 booking(s) marked NoShow.')->assertSuccessful();
        $this->login('customer3@cyberzone.test');
        $this->get('/my/reservations')->assertSee('You missed 2 bookings');
        $this->book('PC10', $this->today('18:00'))->assertSessionHasErrors('reservation');

        // allowed again 7 days after the last NoShow
        $this->at('14:30', 7);
        $this->login('customer3@cyberzone.test');
        $this->book('PC10', now()->format('Y-m-d').'T17:00')->assertSessionHasNoErrors();
    }

    public function test_time_picker_min_is_on_a_quarter_hour(): void
    {
        // bug seen in the browser: at 11:01 the picker allowed 12:01, 12:16 ... and refused 13:00
        Carbon::setTestNow(Carbon::parse(date('Y-m-d').' 11:01:37'));
        $this->login('customer1@cyberzone.test');
        $this->get('/my/reservations')
            ->assertSee('min="'.date('Y-m-d').'T12:15"', false)
            ->assertSee('Earliest '.date('d/m').' 12:15');

        Carbon::setTestNow(Carbon::parse(date('Y-m-d').' 11:15:00')); // already on a quarter: unchanged
        $this->get('/my/reservations')->assertSee('min="'.date('Y-m-d').'T12:15"', false);

        $this->book('PC05', $this->today('13:00'))->assertSessionHasNoErrors(); // the time that was refused before
    }

    public function test_staff_page_and_permissions(): void
    {
        $this->get('/my/reservations')->assertRedirect('/login');
        $this->login('admin@cyberzone.test');
        $this->get('/admin/reservations')->assertForbidden();
        $this->login('customer5@cyberzone.test');
        $this->book('PC11', $this->today('15:00'));
        $rid = DB::table('reservations')->value('id');
        $this->login('staff2@cyberzone.test');
        $this->get('/admin/reservations')->assertOk()->assertSee('PC11')->assertSee('Customer Five')->assertDontSee('Member arrived');
        $this->post("/admin/reservations/{$rid}/cancel")->assertSessionHas('success');
        $this->assertSame('Cancelled', DB::table('reservations')->where('id', $rid)->value('status'));
    }
}
