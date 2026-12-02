<?php

namespace App\Http\Controllers\Panel;

use App\Models\Device;
use App\Models\LocationStaff;
use App\Models\StaffMember;
use App\Services\Audit;
use App\Services\Scanner\DeviceService;
use App\Support\Hosts;
use App\Support\Qr;
use Illuminate\Http\Request;

/** Floor staff with per-location roles and PINs; paired scanner devices. */
class StructureController extends PanelController
{
    public function staff()
    {
        $locIds = $this->locations()->pluck('id');

        return view('panel.structure.staff', [
            'staff' => StaffMember::forCompany($this->company())->with(['locations' => fn ($q) => $q->whereIn('locations.id', $locIds)])->orderBy('name')->get(),
            'locations' => $this->locations()->where('is_virtual', false),
        ]);
    }

    public function storeStaff(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['nullable', 'email'], 'phone' => ['nullable', 'string', 'max:20']]);
        $s = StaffMember::create($data + ['company_id' => $this->company()->id]);
        Audit::log($this->ctx($request), 'staff.created', $s);

        return back()->with('ok', 'Dodano pracownika. Teraz przypisz go do lokalu i nadaj PIN.');
    }

    public function setPin(Request $request, int $id, DeviceService $svc)
    {
        $staff = StaffMember::forCompany($this->company())->findOrFail($id);
        $data = $request->validate(['location_id' => ['required', 'integer'], 'role' => ['required', 'in:WAITER,MANAGER'], 'pin' => ['required', 'string']]);
        $location = $this->location((int) $data['location_id']);
        abort_if($data['role'] === 'MANAGER' && $this->user()->isManager() && false, 403);
        $svc->setStaffPin($this->ctx($request, $location), $staff, $location, $data['role'], $data['pin']);

        return back()->with('ok', 'PIN zapisany dla lokalu '.$location->name.'.');
    }

    public function toggleAssignment(Request $request, int $id)
    {
        $ls = LocationStaff::whereKey($id)->whereHas('staffMember', fn ($q) => $q->where('company_id', $this->company()->id))->firstOrFail();
        $this->location($ls->location_id);
        $ls->update(['active' => ! $ls->active]);
        Audit::log($this->ctx($request), 'staff.assignment_toggled', $ls);

        return back()->with('ok', $ls->active ? 'Dostęp przywrócony.' : 'Dostęp w lokalu zablokowany.');
    }

    public function toggleStaff(Request $request, int $id)
    {
        $this->requireAdmin();
        $s = StaffMember::forCompany($this->company())->findOrFail($id);
        $s->update(['active' => ! $s->active]);

        return back()->with('ok', $s->active ? 'Pracownik aktywny.' : 'Pracownik zablokowany we wszystkich lokalach.');
    }

    public function devices()
    {
        $locIds = $this->locations()->pluck('id');

        return view('panel.structure.devices', [
            'devices' => Device::forCompany($this->company())->whereIn('location_id', $locIds)->with('location')->latest()->get(),
            'locations' => $this->locations()->where('is_virtual', false),
            'pairing' => session('pairing'),
        ]);
    }

    public function createPairing(Request $request, DeviceService $svc)
    {
        $data = $request->validate(['location_id' => ['required', 'integer'], 'name' => ['required', 'string', 'max:80']]);
        $location = $this->location((int) $data['location_id']);
        $r = $svc->createPairing($this->ctx($request, $location), $location, $data['name']);
        $url = Hosts::url(Hosts::scanner(), 'parowanie?kod='.$r['code']);

        return back()->with('pairing', ['code' => $r['code'], 'url' => $url, 'qr' => Qr::svg($url), 'location' => $location->name,
            'expires' => $r['device']->pairing_expires_at->format('H:i')]);
    }

    public function revoke(Request $request, int $id, DeviceService $svc)
    {
        $device = Device::forCompany($this->company())->findOrFail($id);
        $this->location($device->location_id);
        $svc->revoke($this->ctx($request), $device);

        return back()->with('ok', 'Urządzenie odpięte — dostęp unieważniony natychmiast.');
    }
}
