<?php

namespace Tests\Support;

use App\Enums\Module;
use App\Models\Company;
use App\Models\Device;
use App\Models\LegalEntity;
use App\Models\Location;
use App\Models\LocationStaff;
use App\Models\PanelUser;
use App\Models\StaffMember;
use App\Models\VoucherTemplate;
use App\Services\OperationContext;
use App\Services\Scanner\DeviceService;
use App\Services\Scanner\ShiftService;
use Illuminate\Support\Str;

/**
 * Builds a complete tenant: two legal entities (A: Lokal 1 + Sklep Online, B: Lokal 2), templates, staff, device.
 */
trait Fixtures
{
    protected Company $company;

    protected LegalEntity $entityA;

    protected LegalEntity $entityB;

    protected Location $loc1;

    protected Location $loc2;

    protected Location $online;

    protected VoucherTemplate $mpv;

    protected VoucherTemplate $spv;

    protected VoucherTemplate $promo;

    protected VoucherTemplate $openMpv;

    protected StaffMember $waiter;

    protected StaffMember $manager;

    protected LocationStaff $waiterRole;

    protected LocationStaff $managerRole;

    protected Device $device;

    protected string $deviceToken;

    protected PanelUser $owner;

    protected function makeTenant(string $slug = 'bistro', ?array $modules = null): Company
    {
        $this->company = Company::create([
            'name' => 'Bistro '.Str::upper($slug),
            'slug' => $slug,
            'status' => 'ACTIVE',
            'entitled_modules' => $modules ?? Module::values(),
            'contact_email' => 'kontakt@'.$slug.'.pl',
            'settings' => ['pos_payment_name' => 'Bon Grupa', 'loyalty' => ['mode' => 'BOTH', 'points_per_pln' => 1, 'stamp_threshold' => 5000]],
        ]);
        $this->entityA = LegalEntity::create(['company_id' => $this->company->id, 'name' => 'Bistro A sp. z o.o.', 'nip' => '5260250274']);
        $this->entityB = LegalEntity::create(['company_id' => $this->company->id, 'name' => 'Bistro B sp. z o.o.', 'nip' => '7792433421']);
        $this->loc1 = Location::create(['company_id' => $this->company->id, 'legal_entity_id' => $this->entityA->id, 'name' => 'Lokal 1', 'code' => 'LOK-01', 'google_place_id' => 'ChIJtest1']);
        $this->loc2 = Location::create(['company_id' => $this->company->id, 'legal_entity_id' => $this->entityB->id, 'name' => 'Lokal 2', 'code' => 'LOK-02']);
        $this->online = Location::create(['company_id' => $this->company->id, 'legal_entity_id' => $this->entityA->id, 'name' => 'Sklep Online', 'code' => 'ONLINE', 'is_virtual' => true]);

        $base = ['company_id' => $this->company->id, 'validity_days' => 365, 'active' => true];
        $this->mpv = VoucherTemplate::create($base + ['name' => 'Voucher 200 zł', 'type' => 'MONETARY', 'tax_mode' => 'MPV', 'face_value' => 20000]);
        $this->openMpv = VoucherTemplate::create($base + ['name' => 'Voucher dowolna kwota', 'type' => 'MONETARY', 'tax_mode' => 'MPV', 'min_amount' => 5000, 'max_amount' => 100000]);
        $this->spv = VoucherTemplate::create($base + ['name' => 'Kolacja degustacyjna', 'type' => 'ITEM_PACKAGE', 'tax_mode' => 'SPV', 'vat_rate' => 8, 'face_value' => 30000, 'usage_mode' => 'SINGLE', 'scope_text' => 'Menu degustacyjne', 'exclusions_text' => 'BEZ alkoholu']);
        $this->promo = VoucherTemplate::create($base + ['name' => 'Nagroda konkursowa', 'type' => 'ITEM_PACKAGE', 'tax_mode' => 'PROMO', 'face_value' => 8000, 'usage_mode' => 'SINGLE', 'scope_text' => 'Danie główne + deser', 'sold_online' => false, 'sold_stationary' => false]);

        $ctx = OperationContext::system($this->company);
        $svc = app(DeviceService::class);
        $this->waiter = StaffMember::create(['company_id' => $this->company->id, 'name' => 'Kelner Jan']);
        $this->manager = StaffMember::create(['company_id' => $this->company->id, 'name' => 'Manager Ewa']);
        $this->waiterRole = $svc->setStaffPin($ctx, $this->waiter, $this->loc1, LocationStaff::WAITER, '2580');
        $this->managerRole = $svc->setStaffPin($ctx, $this->manager, $this->loc1, LocationStaff::MANAGER, '7391');
        $svc->setStaffPin($ctx, $this->waiter, $this->loc2, LocationStaff::WAITER, '2580'); // same PIN, other location
        $pairing = $svc->createPairing($ctx, $this->loc1, 'Tablet bar');
        $paired = $svc->pair($pairing['code']);
        $this->device = $paired['device'];
        $this->deviceToken = $paired['token'];
        $this->owner = PanelUser::create(['name' => 'Właściciel', 'email' => 'owner@'.$slug.'.pl', 'password' => 'Haslo123!', 'role' => 'OWNER', 'company_id' => $this->company->id]);

        return $this->company;
    }

    protected function waiterCtx(?Location $location = null, ?LocationStaff $role = null): OperationContext
    {
        $location ??= $this->loc1;
        $role ??= $this->waiterRole;
        $shift = app(ShiftService::class)->ensureOpen($location, $role->staff_member_id);

        return new OperationContext($this->company, $location->fresh(), $this->device, $role->staffMember, $role, null, $shift);
    }

    protected function managerCtx(?Location $location = null): OperationContext
    {
        return $this->waiterCtx($location, $this->managerRole);
    }

    protected function ownerCtx(): OperationContext
    {
        return OperationContext::panel($this->owner, $this->company);
    }

    protected function key(): string
    {
        return (string) Str::uuid();
    }
}
