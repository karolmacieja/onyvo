<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CustomerEvent;
use App\Models\Location;
use App\Models\NativePushToken;
use App\Models\Reward;
use App\Models\StaffMember;
use App\Services\Customers\CustomerDirectory;
use App\Services\Notifications\PushService;
use App\Services\Staff\EmployeeBenefits;
use App\Services\Tenancy\Features;
use App\Support\Hosts;
use Illuminate\Http\Request;

/**
 * Stage 4A (shared OVYLY App) and 4B (dedicated white-label apps): discovery catalog, company profile for deep
 * links, explicit joining, native push tokens and the customer's history in one company.
 */
class AppApiController extends Controller
{
    /** Public catalog of companies present in the shared OVYLY App (the "full catalog" visibility mode). */
    public function discover(Request $r)
    {
        $q = Company::query()->whereIn('status', ['ACTIVE', 'TRIAL'])->where('in_ovyly_app', true)->with(['locations' => fn ($l) => $l->where('is_virtual', false)->where('active', true)]);
        if ($s = trim((string) $r->query('q'))) {
            $q->where('name', 'like', "%{$s}%");
        }
        if ($ind = $r->query('industry')) {
            $q->where('industry', $ind);
        }
        if ($city = $r->query('city')) {
            $q->whereHas('locations', fn ($l) => $l->where('city', $city));
        }

        return $q->orderBy('name')->limit(100)->get()->map(fn (Company $c) => $this->profile($c, false));
    }

    /** Profile used after scanning a venue QR / deep link (ovyly://c/{slug}). */
    public function company(string $slug)
    {
        $c = Company::where(fn ($q) => $q->where('slug', $slug)->orWhere('uuid', $slug))->whereIn('status', ['ACTIVE', 'TRIAL'])->firstOrFail();

        return $this->profile($c, true);
    }

    /** Explicit "Dołącz do programu" from the catalog, with consents for THIS company only. */
    public function join(Request $r, CustomerDirectory $customers)
    {
        $data = $r->validate(['consent_terms' => ['accepted'], 'email' => ['nullable', 'boolean'], 'sms' => ['nullable', 'boolean'], 'push' => ['nullable', 'boolean'], 'location_id' => ['nullable', 'integer']]);
        $company = app('tenant');
        $location = ! empty($data['location_id']) ? Location::forCompany($company)->find($data['location_id']) : null;
        $m = $customers->ensureMembership($r->user('sanctum'), $company, $location, 'ovyly_app');
        $customers->setConsents($m, ['terms' => true, 'email' => (bool) ($data['email'] ?? false), 'sms' => (bool) ($data['sms'] ?? false), 'push' => (bool) ($data['push'] ?? false)], 'ovyly_app', $r->ip());

        return response()->json(['joined' => true, 'points' => (int) $m->points_balance], 201);
    }

    public function history(Request $r)
    {
        return CustomerEvent::forCompany(app('tenant'))->where('user_id', $r->user('sanctum')->id)->with('location')->latest('occurred_at')->limit(100)->get()
            ->map(fn ($e) => ['type' => $e->type, 'location' => $e->location?->name, 'amount' => $e->amount, 'at' => $e->occurred_at->toIso8601String()]);
    }

    /** Shared app: no tenant_id. White-label app: its own tenant_id (notifications of that company only). */
    public function registerPush(Request $r, PushService $push)
    {
        $data = $r->validate(['token' => ['required', 'string', 'max:255', 'regex:/^(ExponentPushToken|ExpoPushToken)\[.+\]$/'], 'platform' => ['required', 'in:ios,android'], 'tenant_id' => ['nullable', 'string']]);
        $company = ! empty($data['tenant_id']) ? Company::where('uuid', $data['tenant_id'])->firstOrFail() : null;
        $push->registerNative($r->user('sanctum')->id, $company, $data['token'], $data['platform']);

        return response()->json(['registered' => true], 201);
    }

    public function unregisterPush(Request $r)
    {
        NativePushToken::where('user_id', $r->user('sanctum')->id)->where('token', (string) $r->input('token'))->delete();
        $r->user('sanctum')->currentAccessToken()?->delete();

        return ['ok' => true];
    }

    /**
     * Employee card for the native app. The secret token comes from the card link / QR in the panel; a new card
     * or a revoked one makes it 404. Card data is personal, so it never goes through discovery.
     */
    public function employeeCard(string $token, EmployeeBenefits $benefits)
    {
        $e = StaffMember::where('card_token', $token)->whereNotNull('card_code')->where('active', true)->with(['group', 'company.locations'])->first();
        if (! $e || ! Features::enabled($e->company, 'staff')) {
            throw DomainException::make('employee.card_not_found', 'Ta karta pracownicza jest nieaktywna. Poproś managera o nową.', 404);
        }

        return response()->json(['company' => $this->profile($e->company, false), 'card' => $benefits->cardSummary($e)])->header('Cache-Control', 'no-store');
    }

    private function profile(Company $c, bool $full): array
    {
        $out = [
            'tenant_id' => $c->uuid, 'slug' => $c->slug, 'name' => $c->displayName(), 'industry' => $c->industry, 'tagline' => $c->brand('tagline'),
            'colors' => ['primary' => $c->brand('primary_color', '#14232B'), 'accent' => $c->brand('accent_color', '#45D6AF')],
            'logo_url' => $c->brand('logo_path') ? Hosts::url(Hosts::tenant($c->slug), 'storage/'.$c->brand('logo_path')) : null,
            'web_url' => Hosts::url(Hosts::tenant($c->slug)),
            'in_ovyly_app' => (bool) $c->in_ovyly_app,
            'cities' => $c->locations->where('is_virtual', false)->pluck('city')->filter()->unique()->values(),
            'modules' => ['vouchers' => Features::enabled($c, 'vouchers'), 'rewards' => Features::enabled($c, 'rewards'),
                'shop' => Features::enabled($c, 'vouchers.online'), 'bookings' => Features::enabled($c, 'bookings')],
            'dedicated_app' => $c->setting('enterprise_app.app_store_url') || $c->setting('enterprise_app.play_url')
                ? ['ios' => $c->setting('enterprise_app.app_store_url'), 'android' => $c->setting('enterprise_app.play_url')] : null,
        ];
        if ($full) {
            $out['locations'] = $c->locations()->where('is_virtual', false)->where('active', true)->get()
                ->map(fn ($l) => ['id' => $l->id, 'name' => $l->name, 'address' => $l->address, 'city' => $l->city, 'lat' => $l->lat, 'lng' => $l->lng])->values();
            $out['rewards'] = Features::enabled($c, 'rewards') ? Reward::forCompany($c)->where('active', true)->with('locations')->get()
                ->map(fn ($r) => ['name' => $r->name, 'cost_points' => $r->cost_points, 'cost_stamps' => $r->cost_stamps, 'availability' => $r->locationLabel()]) : [];
            $out['loyalty'] = array_intersect_key((array) $c->setting('loyalty', []), array_flip(['mode', 'points_per_pln', 'stamp_threshold', 'stamps_card_size', 'program_name']));
        }

        return $out;
    }
}
