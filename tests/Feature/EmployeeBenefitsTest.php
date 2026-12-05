<?php

namespace Tests\Feature;

use App\Exceptions\DomainException;
use App\Models\EmployeeAttendance;
use App\Models\EmployeeBenefit;
use App\Models\EmployeeGroup;
use App\Models\StaffMember;
use App\Services\OperationContext;
use App\Services\Scanner\DeviceService;
use App\Services\Staff\EmployeeBenefits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Staff module: employee cards with staff meals on working days and discounts off duty. */
class EmployeeBenefitsTest extends TestCase
{
    use Fixtures;
    use RefreshDatabase;

    private EmployeeGroup $group;

    private StaffMember $cook;

    private EmployeeBenefits $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeTenant();
        $this->svc = app(EmployeeBenefits::class);
        // Meal up to 30 zł once a day, 20% on duty on the rest, 30% off duty, at most 100 zł of discounts a month.
        $this->group = EmployeeGroup::create(['company_id' => $this->company->id, 'name' => 'Kuchnia', 'meal_allowance' => 3000, 'meals_per_day' => 1,
            'on_duty_discount_percent' => 20, 'off_duty_discount_percent' => 30, 'monthly_discount_limit' => 10000]);
        $this->cook = StaffMember::create(['company_id' => $this->company->id, 'name' => 'Marek Kucharz', 'employee_group_id' => $this->group->id]);
        $this->svc->issueCard($this->ownerCtx(), $this->cook);
    }

    private function apply(int $bill, ?OperationContext $ctx = null, ?StaffMember $employee = null): EmployeeBenefit
    {
        return $this->svc->apply($ctx ?? $this->waiterCtx(), ['code' => 'OVYLY:E:'.($employee ?? $this->cook)->fresh()->card_code,
            'bill_total' => $bill, 'pos_receipt_number' => 'R/'.random_int(100, 999), 'idempotency_key' => $this->key()]);
    }

    private function scheduleToday(): void
    {
        $this->svc->saveSchedule($this->ownerCtx(), [$this->cook->id], today(), today(), [$this->cook->id => [today()->toDateString()]]);
    }

    public function test_off_duty_gets_the_off_duty_discount(): void
    {
        $b = $this->apply(10000);
        $this->assertSame('DISCOUNT', $b->type);
        $this->assertFalse($b->on_duty);
        $this->assertSame([0, 3000, 30, 7000], [(int) $b->meal_amount, (int) $b->discount_amount, (int) $b->discount_percent, (int) $b->payable]);
    }

    public function test_working_day_gives_a_staff_meal_once_then_the_on_duty_discount(): void
    {
        $this->scheduleToday();
        $meal = $this->apply(5000);
        $this->assertSame('MEAL', $meal->type);
        $this->assertSame('SCHEDULE', $meal->duty_source);
        $this->assertSame([3000, 400, 1600], [(int) $meal->meal_amount, (int) $meal->discount_amount, (int) $meal->payable], '30 zł meal, 20% off the remaining 20 zł');

        $second = $this->apply(5000);
        $this->assertSame('DISCOUNT', $second->type, 'one meal per day');
        $this->assertSame(1000, (int) $second->discount_amount);

        // Voiding the meal gives it back.
        $this->svc->void($this->waiterCtx(), $meal->id, 'pomyłka', 'void:'.$meal->id);
        $this->assertSame('MEAL', $this->apply(2000)->type);
    }

    public function test_monthly_discount_limit_caps_discounts_but_not_meals(): void
    {
        $this->assertSame(9000, (int) $this->apply(30000)->discount_amount);
        $capped = $this->apply(30000);
        $this->assertSame(1000, (int) $capped->discount_amount, 'only 10 zł left of the 100 zł limit');
        try {
            $this->apply(5000);
            $this->fail('discount above the limit');
        } catch (DomainException $e) {
            $this->assertSame('employee.no_benefit', $e->key);
        }
        $this->scheduleToday();
        $meal = $this->apply(5000);
        $this->assertSame([3000, 0, 2000], [(int) $meal->meal_amount, (int) $meal->discount_amount, (int) $meal->payable]);
        $this->assertSame(10000, $this->svc->discountUsed($this->cook));
    }

    public function test_nobody_applies_their_own_card_without_another_manager(): void
    {
        $this->waiter->forceFill(['employee_group_id' => $this->group->id])->save();
        $this->svc->issueCard($this->ownerCtx(), $this->waiter);
        try {
            $this->apply(5000, $this->waiterCtx(), $this->waiter);
            $this->fail('self service accepted');
        } catch (DomainException $e) {
            $this->assertSame('employee.self_service', $e->key);
        }
        $approved = $this->waiterCtx()->withAuthorization(app(DeviceService::class)->authorizeManager($this->device, '7391'));
        $this->assertSame('DISCOUNT', $this->apply(5000, $approved, $this->waiter)->type);
        $this->assertSame('DISCOUNT', $this->apply(5000, $this->managerCtx(), $this->waiter)->type, 'served by a colleague');
    }

    public function test_attendance_sources_and_location_scope(): void
    {
        // A waiter logging in with a PIN is at work.
        $this->svc->recordPinLogin($this->waiterRole);
        $this->assertSame('PIN', $this->svc->dutyToday($this->waiter)?->source);

        // Check-in needs a manager.
        try {
            $this->svc->checkIn($this->waiterCtx(), $this->cook);
            $this->fail('waiter checked in');
        } catch (DomainException $e) {
            $this->assertSame('auth.manager_required', $e->key);
        }
        $this->svc->checkIn($this->managerCtx(), $this->cook);
        $this->assertSame('MANAGER', $this->svc->dutyToday($this->cook)?->source);

        // Saving the schedule never removes scanner check-ins.
        $this->svc->saveSchedule($this->ownerCtx(), [$this->cook->id], today()->startOfWeek(), today()->endOfWeek(), []);
        $this->assertSame(1, EmployeeAttendance::where('staff_member_id', $this->cook->id)->count());

        $this->group->update(['location_scope' => 'SELECTED_LOCATIONS']);
        $this->group->locations()->sync([$this->loc2->id]);
        try {
            $this->apply(5000);
            $this->fail('card used outside its locations');
        } catch (DomainException $e) {
            $this->assertSame('employee.not_eligible', $e->key);
        }
    }

    public function test_new_card_invalidates_the_old_code_and_replays_are_idempotent(): void
    {
        $data = ['code' => $this->cook->card_code, 'bill_total' => 4000, 'pos_receipt_number' => 'R/11', 'idempotency_key' => 'emp-1'];
        $a = $this->svc->apply($this->waiterCtx(), $data);
        $this->assertSame($a->id, $this->svc->apply($this->waiterCtx(), $data)->id);
        $this->assertSame(1, EmployeeBenefit::count());

        $old = $this->cook->card_code;
        $this->svc->issueCard($this->ownerCtx(), $this->cook);
        $this->assertNotSame($old, $this->cook->fresh()->card_code);
        $this->expectExceptionMessage('Nie znaleziono karty pracowniczej');
        $this->svc->findByCard($this->company, $old);
    }

    public function test_scanner_panel_and_phone_card_flow(): void
    {
        $scanner = 'http://skaner.'.config('ovyly.root_domain');
        $pair = app(DeviceService::class)->createPairing(OperationContext::system($this->company), $this->loc1, 'Test');
        $res = $this->post($scanner.'/parowanie', ['code' => $pair['code']]);
        $cookie = collect($res->headers->getCookies())->firstWhere(fn ($c) => $c->getName() === config('ovyly.scanner.device_cookie'))->getValue();
        $this->withUnencryptedCookie(config('ovyly.scanner.device_cookie'), $cookie);
        $this->post($scanner.'/pin', ['pin' => '7391'])->assertRedirect('/');
        $this->assertSame('PIN', $this->svc->dutyToday($this->manager)?->source, 'PIN login = at work');

        $code = $this->cook->fresh()->card_code;
        $this->post($scanner.'/podglad', ['code' => 'OVYLY:E:'.$code])->assertRedirect('/pracownik?karta='.$code);
        $this->get($scanner.'/pracownik?karta='.$code)->assertOk()->assertSee('Marek Kucharz')->assertSee('POZA PRACĄ');
        $this->post($scanner.'/pracownik/obecnosc', ['code' => $code])->assertRedirect('/pracownik?karta='.$code);
        $this->get($scanner.'/pracownik?karta='.$code)->assertOk()->assertSee('W PRACY DZIŚ');
        $this->post($scanner.'/pracownik/nalicz', ['code' => $code, 'bill_total' => '50,00', 'pos_receipt_number' => 'R/321', 'idempotency_key' => $this->key()])->assertRedirect();
        $b = EmployeeBenefit::latest('id')->first();
        $this->get($scanner.'/pracownik/potwierdzenie/'.$b->id)->assertOk()->assertSee('POSIŁEK PRACOWNICZY: 30,00')->assertSee('16,00');
        $this->post($scanner.'/pracownik/storno/'.$b->id, ['reason' => 'pomyłka'])->assertRedirect();
        $this->get($scanner.'/pracownik/potwierdzenie/'.$b->id)->assertSee('ANULOWANO');

        $panel = 'http://panel.'.config('ovyly.root_domain');
        foreach (['/pracownicy', '/pracownicy/grafik', '/pracownicy/'.$this->cook->id, '/zasoby/grupy-pracownicze', '/raporty/employee-benefits', '/raporty/employee-benefits?format=xlsx'] as $p) {
            $this->actingAs($this->owner, 'panel')->get($panel.$p)->assertOk();
        }
        $this->actingAs($this->owner, 'panel')->post($panel.'/pracownicy/grafik', ['week' => today()->toDateString(), 'days' => [$this->cook->id => [today()->toDateString()]]])->assertRedirect();
        $this->assertTrue(EmployeeAttendance::where('staff_member_id', $this->cook->id)->where('source', 'SCHEDULE')->exists());

        $tenant = 'http://'.$this->company->slug.'.'.config('ovyly.root_domain');
        $this->get($tenant.'/karta-pracownicza/'.$this->cook->fresh()->card_token)->assertOk()->assertSee($code)->assertSee('w pracy dziś');
        $this->get($tenant.'/karta-pracownicza/nieprawidlowy')->assertNotFound();
    }

    public function test_native_app_reads_the_card_by_its_secret_token(): void
    {
        $api = 'http://api.'.config('ovyly.root_domain').'/v1';
        $token = $this->cook->fresh()->card_token;
        $this->scheduleToday();
        $this->apply(5000);
        $this->getJson($api.'/employee-cards/'.$token)->assertOk()
            ->assertJsonPath('company.tenant_id', $this->company->uuid)
            ->assertJsonPath('card.name', 'Marek Kucharz')
            ->assertJsonPath('card.qr', 'OVYLY:E:'.$this->cook->fresh()->card_code)
            ->assertJsonPath('card.on_duty', true)
            ->assertJsonPath('card.meals_left_today', 0)
            ->assertJsonPath('card.discount_used_month', 400)
            ->assertJsonPath('card.discount_left_month', 9600);

        $this->svc->issueCard($this->ownerCtx(), $this->cook);
        $this->getJson($api.'/employee-cards/'.$token)->assertNotFound()->assertJsonPath('error', 'employee.card_not_found');
        $this->getJson($api.'/employee-cards/'.$this->cook->fresh()->card_token)->assertOk();
        $this->svc->revokeCard($this->ownerCtx(), $this->cook);
        $this->getJson($api.'/employee-cards/'.str_repeat('a', 40))->assertNotFound();
    }

    public function test_module_switched_off_hides_everything(): void
    {
        $this->company->update(['entitled_modules' => ['vouchers', 'reviews']]);
        $panel = 'http://panel.'.config('ovyly.root_domain');
        $this->actingAs($this->owner, 'panel')->get($panel.'/pracownicy')->assertNotFound();
        $tenant = 'http://'.$this->company->slug.'.'.config('ovyly.root_domain');
        $this->get($tenant.'/karta-pracownicza/'.$this->cook->fresh()->card_token)->assertNotFound();
    }
}
