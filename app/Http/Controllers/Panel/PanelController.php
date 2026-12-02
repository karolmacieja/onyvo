<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Location;
use App\Models\PanelUser;
use App\Services\OperationContext;
use Illuminate\Http\Request;

abstract class PanelController extends Controller
{
    protected function company(): Company
    {
        return app('panelCompany');
    }

    protected function user(): PanelUser
    {
        return auth('panel')->user();
    }

    protected function ctx(Request $request, ?Location $location = null): OperationContext
    {
        return OperationContext::panel($this->user(), $this->company(), $location, $request->ip());
    }

    protected function requireAdmin(): void
    {
        abort_unless($this->user()->isSuperAdmin() || $this->user()->isCompanyAdmin(), 403, 'Sekcja dostępna dla administratora sieci.');
    }

    /** Locations the panel user can see (managers: only assigned ones). */
    protected function locations()
    {
        $q = Location::forCompany($this->company())->orderBy('is_virtual')->orderBy('name');
        $scope = $this->user()->locationScope();

        return $scope === null ? $q->get() : $q->whereIn('id', $scope)->get();
    }

    protected function location(int $id): Location
    {
        $loc = Location::forCompany($this->company())->findOrFail($id);
        abort_unless($this->user()->canAccessLocation($loc), 403);

        return $loc;
    }
}
