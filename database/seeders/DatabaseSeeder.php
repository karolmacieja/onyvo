<?php

namespace Database\Seeders;

use App\Enums\Module;
use App\Models\Addon;
use App\Models\BookingResource;
use App\Models\Company;
use App\Models\Contest;
use App\Models\EmployeeGroup;
use App\Models\LegalEntity;
use App\Models\Location;
use App\Models\LocationStaff;
use App\Models\Mission;
use App\Models\ModulePrice;
use App\Models\PanelUser;
use App\Models\PaymentGateway;
use App\Models\Plan;
use App\Models\Reward;
use App\Models\StaffMember;
use App\Models\VoucherDesign;
use App\Models\VoucherTemplate;
use App\Services\Customers\CustomerDirectory;
use App\Services\Loyalty\LoyaltyService;
use App\Services\OperationContext;
use App\Services\Scanner\DeviceService;
use App\Services\Scanner\ShiftService;
use App\Services\Staff\EmployeeBenefits;
use App\Services\Vouchers\VoucherIssuer;
use App\Services\Vouchers\VoucherRedeemer;
use Illuminate\Database\Seeder;

/**
 * Demo data: operator, plans/pricing, network "Bistro Demo" (2 legal entities, 3 locations + online shop),
 * staff with PINs, voucher templates and designs, rewards/missions/contest, sample vouchers and customers.
 * Passwords: Haslo12345! · PINs: waiter 2580, manager 7391 (Lokal Centrum).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->pricing();
        PanelUser::updateOrCreate(['email' => 'operator@ovyly.pl'], ['name' => 'Operator OVYLY', 'password' => 'Haslo12345!', 'role' => PanelUser::SUPERADMIN]);
        $company = $this->bistro();
        $this->kawiarnia();
        $this->command?->info('Demo: panel operator@ovyly.pl / owner@bistro.demo, hasło Haslo12345!; skaner PIN 2580 (kelner), 7391 (manager).');
        $this->command?->info('Sieć: '.$company->slug.'.'.config('ovyly.root_domain'));
    }

    private function pricing(): void
    {
        $plans = [
            ['vouchers-only', 'Same Vouchery', 'Pełny moduł voucherów + opinie Google', ['vouchers', 'payments', 'reviews', 'analytics'], 19900, 0, 300, 1],
            ['loyalty-only', 'Sama Lojalność', 'Program lojalnościowy z PWA i Wallet + opinie Google', ['rewards', 'reviews', 'analytics'], 19900, 10, 300, 2],
            ['full', 'Pakiet Pełny', 'Vouchery + Lojalność + CRM + Marketing + opinie Google', ['vouchers', 'rewards', 'payments', 'reviews', 'analytics', 'crm', 'marketing'], 34900, 8, 500, 3],
            ['custom', 'Własny pakiet', 'Kompozytor: dowolne moduły OVYLY', [], 0, 10, 300, 4],
        ];
        foreach ($plans as [$slug, $name, $desc, $modules, $base, $perUser, $included, $pos]) {
            Plan::updateOrCreate(['slug' => $slug], ['name' => $name, 'description' => $desc, 'modules' => array_values(array_unique(array_merge($modules, Module::standard()))),
                'base_fee' => $base, 'per_user_fee' => $perUser, 'included_users' => $included, 'is_custom' => $slug === 'custom', 'position' => $pos, 'active' => true]);
        }
        foreach (['vouchers' => 14900, 'rewards' => 14900, 'bookings' => 9900, 'crm' => 7900, 'marketing' => 7900, 'payments' => 4900, 'integrations' => 9900, 'staff' => 4900] as $m => $fee) {
            ModulePrice::updateOrCreate(['module' => $m], ['base_fee' => $fee]);
        }
        foreach ([
            [Addon::CUSTOM_DOMAIN, 'Własna domena klienta', 4900, 0],
            [Addon::OVYLY_APP, 'Promocja we wspólnej OVYLY App', 0, 0],
            [Addon::ENTERPRISE_APP, 'Dedykowana aplikacja white-label (Enterprise)', 99900, 999900],
        ] as [$slug, $name, $monthly, $setup]) {
            Addon::updateOrCreate(['slug' => $slug], ['name' => $name, 'monthly_fee' => $monthly, 'setup_fee' => $setup]);
        }
    }

    private function bistro(): Company
    {
        $company = Company::updateOrCreate(['slug' => 'bistro'], [
            'name' => 'Bistro Demo', 'status' => 'ACTIVE', 'industry' => 'gastro', 'plan_id' => Plan::where('slug', 'full')->value('id'),
            'entitled_modules' => Module::values(), 'contact_email' => 'kontakt@bistro.demo',
            'branding' => ['app_name' => 'Bistro Club', 'short_name' => 'Bistro', 'primary_color' => '#14232B', 'accent_color' => '#45D6AF', 'tagline' => 'Smak, który wraca.'],
            'settings' => ['pos_payment_name' => 'Bon Grupa', 'loyalty' => ['mode' => 'BOTH', 'points_per_pln' => 1, 'stamp_threshold' => 5000, 'stamps_card_size' => 10, 'welcome_points' => 50, 'program_name' => 'Bistro Club'],
                'reviews' => ['delay_minutes' => 120, 'show_manager_link' => true]],
        ]);
        $company->addons()->sync(Addon::whereIn('slug', [Addon::CUSTOM_DOMAIN])->pluck('id'));
        if ($company->locations()->exists()) {
            return $company;
        }
        $a = LegalEntity::create(['company_id' => $company->id, 'name' => 'Bistro Centrum sp. z o.o.', 'nip' => '5260250274', 'address' => 'ul. Święty Marcin 1, Poznań']);
        $b = LegalEntity::create(['company_id' => $company->id, 'name' => 'Bistro Jeżyce sp. z o.o.', 'nip' => '7792433421', 'address' => 'ul. Dąbrowskiego 10, Poznań']);
        $online = Location::create(['company_id' => $company->id, 'legal_entity_id' => $a->id, 'name' => 'Sklep Online / Centrala', 'code' => 'ONLINE', 'is_virtual' => true]);
        $l1 = Location::create(['company_id' => $company->id, 'legal_entity_id' => $a->id, 'name' => 'Bistro Centrum', 'code' => 'LOK-01', 'address' => 'ul. Święty Marcin 1', 'city' => 'Poznań', 'lat' => 52.4064, 'lng' => 16.9252, 'google_place_id' => 'ChIJDemoCentrum', 'manager_email' => 'centrum@bistro.demo']);
        $l2 = Location::create(['company_id' => $company->id, 'legal_entity_id' => $a->id, 'name' => 'Bistro Stary Rynek', 'code' => 'LOK-02', 'address' => 'Stary Rynek 50', 'city' => 'Poznań', 'google_place_id' => 'ChIJDemoRynek']);
        $l3 = Location::create(['company_id' => $company->id, 'legal_entity_id' => $b->id, 'name' => 'Bistro Jeżyce', 'code' => 'LOK-03', 'address' => 'ul. Dąbrowskiego 10', 'city' => 'Poznań']);

        PanelUser::updateOrCreate(['email' => 'owner@bistro.demo'], ['name' => 'Anna Właścicielka', 'password' => 'Haslo12345!', 'role' => PanelUser::OWNER, 'company_id' => $company->id]);
        $mgr = PanelUser::updateOrCreate(['email' => 'manager@bistro.demo'], ['name' => 'Marek Manager', 'password' => 'Haslo12345!', 'role' => PanelUser::MANAGER, 'company_id' => $company->id]);
        $mgr->locations()->sync([$l1->id]);
        PaymentGateway::create(['company_id' => $company->id, 'legal_entity_id' => $a->id, 'provider' => 'mock', 'credentials' => [], 'sandbox' => true]);

        $ctx = OperationContext::system($company);
        $devices = app(DeviceService::class);
        $jan = StaffMember::create(['company_id' => $company->id, 'name' => 'Jan Kelner']);
        $ewa = StaffMember::create(['company_id' => $company->id, 'name' => 'Ewa Manager']);
        $wait1 = $devices->setStaffPin($ctx, $jan, $l1, LocationStaff::WAITER, '2580');
        $devices->setStaffPin($ctx, $ewa, $l1, LocationStaff::MANAGER, '7391');
        $devices->setStaffPin($ctx, $jan, $l3, LocationStaff::WAITER, '2580');
        $devices->setStaffPin($ctx, $ewa, $l3, LocationStaff::MANAGER, '7391');
        // Staff module: benefit groups and employee cards (cook works today by the schedule).
        $sala = EmployeeGroup::create(['company_id' => $company->id, 'name' => 'Sala', 'meal_allowance' => 2500, 'meals_per_day' => 1, 'on_duty_discount_percent' => 20, 'off_duty_discount_percent' => 30, 'monthly_discount_limit' => 30000]);
        $kuchnia = EmployeeGroup::create(['company_id' => $company->id, 'name' => 'Kuchnia', 'meal_allowance' => 3000, 'meals_per_day' => 2, 'on_duty_discount_percent' => 20, 'off_duty_discount_percent' => 30, 'monthly_discount_limit' => 30000]);
        EmployeeGroup::create(['company_id' => $company->id, 'name' => 'Biuro', 'off_duty_discount_percent' => 20, 'monthly_discount_limit' => 20000]);
        $marek = StaffMember::create(['company_id' => $company->id, 'name' => 'Marek Kucharz', 'phone' => '600700800', 'employee_group_id' => $kuchnia->id]);
        $jan->forceFill(['employee_group_id' => $sala->id])->save();
        $benefits = app(EmployeeBenefits::class);
        $benefits->issueCard($ctx, $jan);
        $benefits->issueCard($ctx, $marek);
        $benefits->saveSchedule($ctx, [$marek->id], today()->startOfWeek(), today()->endOfWeek(),
            [$marek->id => collect(range(0, 4))->map(fn ($i) => today()->startOfWeek()->addDays($i)->toDateString())->push(today()->toDateString())->all()]);

        $pair = $devices->createPairing($ctx, $l1, 'Tablet bar (demo)');
        $device = $devices->pair($pair['code'], 'seeder')['device'];

        $classic = VoucherDesign::create(['company_id' => $company->id, 'name' => 'Klasyczny', 'category' => 'classic', 'config' => VoucherDesign::defaultConfig(), 'is_default' => true]);
        $xmas = VoucherDesign::create(['company_id' => $company->id, 'name' => 'Świąteczny', 'category' => 'christmas', 'season_from' => '11-15', 'season_to' => '12-24',
            'config' => array_replace_recursive(VoucherDesign::defaultConfig(), ['background_color' => '#7A1F2B', 'accent_color' => '#F2C230', 'title' => 'Świąteczny voucher'])]);
        VoucherDesign::create(['company_id' => $company->id, 'name' => 'Urodzinowy', 'category' => 'birthday',
            'config' => array_replace_recursive(VoucherDesign::defaultConfig(), ['background_color' => '#E9F3EE', 'text_color' => '#14232B', 'accent_color' => '#C8384B', 'title' => 'Wszystkiego najlepszego!', 'fonts' => ['dedication' => 'DejaVu Serif']])]);

        $base = ['company_id' => $company->id, 'active' => true, 'validity_days' => 365];
        $t200 = VoucherTemplate::create($base + ['name' => 'Voucher kwotowy', 'description' => 'Na dowolne pozycje z menu.', 'type' => 'MONETARY', 'tax_mode' => 'MPV', 'amount_options' => [10000, 20000, 30000], 'min_amount' => 5000, 'max_amount' => 200000, 'default_design_id' => $classic->id, 'position' => 1]);
        $t100 = VoucherTemplate::create($base + ['name' => 'Voucher 100 zł bez alkoholu', 'type' => 'MONETARY_RESTRICTED', 'tax_mode' => 'MPV', 'face_value' => 10000, 'exclusions_text' => 'BEZ alkoholu i wyrobów tytoniowych', 'external_pos_category_ids' => ['MAIN', 'DESSERT'], 'position' => 2]);
        $dinner = VoucherTemplate::create($base + ['name' => 'Kolacja degustacyjna dla 2 osób', 'description' => '5 dań, bez alkoholu.', 'type' => 'ITEM_PACKAGE', 'tax_mode' => 'SPV', 'vat_rate' => 8, 'face_value' => 39000, 'usage_mode' => 'SINGLE', 'scope_text' => 'Menu degustacyjne 5 dań dla 2 osób', 'exclusions_text' => 'BEZ alkoholu', 'location_scope' => 'SELECTED_LOCATIONS', 'position' => 3]);
        $dinner->locations()->sync([$l1->id, $l2->id]);
        $promo = VoucherTemplate::create($base + ['name' => 'Nagroda konkursowa: danie + deser', 'type' => 'ITEM_PACKAGE', 'tax_mode' => 'PROMO', 'face_value' => 8000, 'clearing_value' => 0, 'usage_mode' => 'SINGLE', 'scope_text' => 'TYLKO danie główne + deser', 'exclusions_text' => 'BEZ alkoholu', 'campaign_note' => 'Nagroda z konkursu Instagram', 'sold_online' => false, 'sold_stationary' => false, 'validity_days' => 90]);

        $coffee = Reward::create(['company_id' => $company->id, 'name' => 'Kawa gratis', 'cost_points' => 150, 'valid_days' => 30]);
        $dessert = Reward::create(['company_id' => $company->id, 'name' => 'Deser dnia', 'cost_stamps' => 10, 'valid_days' => 30]);
        $brunch = Reward::create(['company_id' => $company->id, 'name' => 'Brunch weekendowy', 'cost_points' => 900, 'location_scope' => 'SELECTED_LOCATIONS', 'valid_days' => 60]);
        $brunch->locations()->sync([$l2->id]);
        Mission::create(['company_id' => $company->id, 'name' => '3 wizyty w miesiącu', 'description' => 'Odwiedź nas 3 razy w miesiącu i odbierz bonus.', 'kind' => 'VISITS', 'target' => 3, 'period' => 'MONTH', 'reward_points' => 100]);
        Mission::create(['company_id' => $company->id, 'name' => 'Odkrywca', 'description' => 'Odwiedź 3 różne lokale Bistro.', 'kind' => 'DISTINCT_LOCATIONS', 'target' => 3, 'period' => 'ALL_TIME', 'reward_points' => 300]);
        Contest::create(['company_id' => $company->id, 'name' => 'Losowanie kolacji', 'rules' => 'Każda wizyta w grudniu to los. Nagroda: voucher konkursowy.', 'mode' => 'DRAW', 'entry_rule' => 'VISITS',
            'starts_at' => now()->startOfMonth(), 'ends_at' => now()->endOfMonth(), 'winners_count' => 1, 'prize_kind' => 'VOUCHER', 'prize_voucher_template_id' => $promo->id]);
        BookingResource::create(['company_id' => $company->id, 'location_id' => $l1->id, 'name' => 'Stolik 4', 'kind' => 'TABLE', 'capacity' => 4, 'slot_minutes' => 120,
            'opening_hours' => collect(range(1, 7))->mapWithKeys(fn ($d) => [(string) $d => ['12:00', '22:00']])->all()]);

        // Sample activity: sales, a redemption in another legal entity (clearing), loyalty scans.
        $shift = app(ShiftService::class)->ensureOpen($l1, $jan->id);
        $wctx = new OperationContext($company, $l1, $device, $jan, $wait1, null, $shift);
        $issuer = app(VoucherIssuer::class);
        $v1 = $issuer->sellStationary($wctx, ['template_id' => $t200->id, 'amount' => 20000, 'payment_method' => 'CASH', 'recipient_email' => 'gosc@example.com', 'dedication' => 'Sto lat!', 'idempotency_key' => 'seed-1']);
        $issuer->sellStationary($wctx, ['template_id' => $t100->id, 'payment_method' => 'CARD', 'recipient_phone' => '600100200', 'purchaser_nip' => '5260250274', 'idempotency_key' => 'seed-2']);
        $ewaRole = LocationStaff::where('location_id', $l3->id)->where('staff_member_id', $ewa->id)->first();
        $ctx3 = new OperationContext($company, $l3, null, $ewa, $ewaRole, null, app(ShiftService::class)->ensureOpen($l3, $ewa->id));
        app(VoucherRedeemer::class)->redeem($ctx3, ['code' => $v1->code, 'amount' => 7500, 'bill_total' => 9800, 'pos_receipt_number' => 'J/1024', 'idempotency_key' => 'seed-3']);
        app(VoucherIssuer::class)->generatePaperSeries(OperationContext::panel(PanelUser::where('email', 'owner@bistro.demo')->first(), $company), $t200, 20, null, 'Blankiety demo');

        $customers = app(CustomerDirectory::class);
        foreach ([['600111222', 'ola@example.com', 'Ola'], ['600333444', 'piotr@example.com', 'Piotr']] as $i => [$phone, $email, $name]) {
            $u = $customers->findOrCreate($phone, $email, $name);
            $m = $customers->ensureMembership($u, $company, $l1, 'seed');
            $customers->setConsents($m, ['terms' => true, 'email' => true], 'seed');
            app(LoyaltyService::class)->earn($wctx, $phone, 12500 + $i * 5000, null, 'seed-loyalty-'.$i);
        }

        return $company;
    }

    private function kawiarnia(): void
    {
        $company = Company::updateOrCreate(['slug' => 'kawiarnia'], [
            'name' => 'Kawiarnia Mięta', 'status' => 'TRIAL', 'industry' => 'gastro', 'plan_id' => Plan::where('slug', 'loyalty-only')->value('id'),
            'entitled_modules' => ['rewards', 'reviews', 'analytics'], 'trial_ends_at' => now()->addDays(30), 'contact_email' => 'hej@kawiarnia.demo',
            'branding' => ['primary_color' => '#2F4F3A', 'accent_color' => '#E9C46A', 'app_name' => 'Mięta'],
            'settings' => ['loyalty' => ['mode' => 'STAMPS', 'points_per_pln' => 0, 'stamp_threshold' => 0, 'stamps_card_size' => 8, 'welcome_points' => 0]],
        ]);
        if ($company->locations()->exists()) {
            return;
        }
        $e = LegalEntity::create(['company_id' => $company->id, 'name' => 'Mięta Karolina Nowak', 'nip' => '7792433421']);
        Location::create(['company_id' => $company->id, 'legal_entity_id' => $e->id, 'name' => 'Sklep Online / Centrala', 'code' => 'ONLINE', 'is_virtual' => true]);
        Location::create(['company_id' => $company->id, 'legal_entity_id' => $e->id, 'name' => 'Mięta Łazarz', 'code' => 'LOK-01', 'city' => 'Poznań']);
        PanelUser::updateOrCreate(['email' => 'owner@kawiarnia.demo'], ['name' => 'Karolina', 'password' => 'Haslo12345!', 'role' => PanelUser::OWNER, 'company_id' => $company->id]);
        Reward::create(['company_id' => $company->id, 'name' => 'Ósma kawa gratis', 'cost_stamps' => 8]);
    }
}
