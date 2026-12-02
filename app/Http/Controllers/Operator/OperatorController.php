<?php

namespace App\Http\Controllers\Operator;

use App\Enums\Module;
use App\Http\Controllers\Controller;
use App\Models\Addon;
use App\Models\BillingPeriod;
use App\Models\Company;
use App\Models\DemoRequest;
use App\Models\IntegrationLog;
use App\Models\LegalEntity;
use App\Models\Location;
use App\Models\MessageLog;
use App\Models\ModulePrice;
use App\Models\PanelUser;
use App\Models\Plan;
use App\Models\PlatformCost;
use App\Services\Audit;
use App\Services\Billing\KpiService;
use App\Services\Billing\PricingCalculator;
use App\Services\OperationContext;
use App\Support\Codes;
use App\Support\Hosts;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** SuperAdmin (platform operator): tenants, plans & pricing, entitlements, billing, KPIs, monitoring. */
class OperatorController extends Controller
{
    public function dashboard(KpiService $kpi)
    {
        return view('operator.dashboard', [
            'kpi' => $kpi->all(),
            'companies' => Company::count(),
            'locations' => Location::where('is_virtual', false)->count(),
            'users' => DB::table('users')->count(),
            'gmv' => (int) DB::table('voucher_transactions')->where('type', 'ISSUE')->where('created_at', '>=', now()->startOfMonth())->sum('paid_amount'),
            'failures' => MessageLog::where('status', '!=', 'SENT')->where('created_at', '>=', now()->subDay())->count()
                + IntegrationLog::where('success', false)->where('created_at', '>=', now()->subDay())->count(),
            'demos' => DemoRequest::whereNull('handled_at')->count(),
        ]);
    }

    public function companies(Request $request, PricingCalculator $pricing)
    {
        $q = Company::with('plan')->withCount(['locations' => fn ($q) => $q->where('is_virtual', false), 'memberships'])->orderBy('name');
        if ($s = $request->query('q')) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('slug', 'like', "%{$s}%"));
        }

        return view('operator.companies', ['companies' => $q->get(), 'pricing' => $pricing]);
    }

    public function createCompany()
    {
        return view('operator.company-form', ['company' => null, 'plans' => Plan::where('active', true)->orderBy('position')->get(), 'addons' => Addon::all()]);
    }

    public function editCompany(int $id)
    {
        return view('operator.company-form', ['company' => Company::with('addons')->findOrFail($id),
            'plans' => Plan::orderBy('position')->get(), 'addons' => Addon::all()]);
    }

    /** Create a tenant with its first legal entity, the virtual online location and the owner account. */
    public function storeCompany(Request $request)
    {
        $data = $this->validateCompany($request, null);
        $owner = $request->validate([
            'owner_name' => ['required', 'string', 'max:120'], 'owner_email' => ['required', 'email', 'unique:panel_users,email'],
            'owner_password' => ['required', 'string', 'min:10'], 'entity_name' => ['required', 'string', 'max:160'], 'entity_nip' => ['required', 'string'],
        ]);
        abort_unless(Codes::validNip($owner['entity_nip']), 422, 'Nieprawidłowy NIP.');
        $company = DB::transaction(function () use ($data, $owner, $request) {
            $company = Company::create($this->companyAttributes($data));
            $company->addons()->sync($data['addons'] ?? []);
            $entity = LegalEntity::create(['company_id' => $company->id, 'name' => $owner['entity_name'], 'nip' => preg_replace('/\D/', '', $owner['entity_nip'])]);
            Location::create(['company_id' => $company->id, 'legal_entity_id' => $entity->id, 'name' => 'Sklep Online / Centrala', 'code' => 'ONLINE', 'is_virtual' => true]);
            PanelUser::create(['name' => $owner['owner_name'], 'email' => strtolower($owner['owner_email']), 'password' => $owner['owner_password'],
                'role' => PanelUser::OWNER, 'company_id' => $company->id]);
            Audit::log(OperationContext::panel($request->user('panel'), $company), 'company.created', $company);

            return $company;
        });

        return redirect('/operator/sieci')->with('ok', "Sieć {$company->name} utworzona: ".Hosts::tenant($company->slug));
    }

    public function updateCompany(Request $request, int $id)
    {
        $company = Company::findOrFail($id);
        $data = $this->validateCompany($request, $company);
        $attrs = $this->companyAttributes($data);
        if ($attrs['status'] === 'CANCELLED' && $company->status !== 'CANCELLED') {
            $attrs['cancelled_at'] = now();
        }
        $settings = $company->settings ?? [];
        $settings['enterprise_app'] = array_filter(['ios_bundle' => $data['ea_ios_bundle'] ?? null, 'android_package' => $data['ea_android_package'] ?? null,
            'app_store_url' => $data['ea_app_store_url'] ?? null, 'play_url' => $data['ea_play_url'] ?? null]);
        $attrs['settings'] = $settings;
        $company->update($attrs);
        $company->addons()->sync($data['addons'] ?? []);
        Cache::forget('tenant-host:'.Hosts::tenant($company->slug));
        Audit::log(OperationContext::panel($request->user('panel'), $company), 'company.updated', $company, null, ['entitled' => $company->entitled_modules]);

        return back()->with('ok', 'Zapisano. Uprawnienia pakietowe (poziom 1) obowiązują natychmiast.');
    }

    public function enter(Request $request, int $id)
    {
        $company = Company::findOrFail($id);
        $request->session()->put('panel_company_id', $company->id);

        return redirect('/')->with('info', 'Pracujesz w kontekście sieci '.$company->name.'.');
    }

    public function leave(Request $request)
    {
        $request->session()->forget('panel_company_id');

        return redirect('/operator');
    }

    public function pricing()
    {
        return view('operator.pricing', ['plans' => Plan::orderBy('position')->get(), 'modulePrices' => ModulePrice::pluck('base_fee', 'module'),
            'addons' => Addon::all(), 'costs' => PlatformCost::orderByDesc('period')->limit(12)->get()]);
    }

    public function savePlan(Request $request)
    {
        $data = $request->validate([
            'id' => ['nullable', 'integer'], 'slug' => ['required', 'alpha_dash', 'max:40'], 'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'], 'modules' => ['nullable', 'array'], 'modules.*' => [Rule::in(Module::values())],
            'base_fee' => ['required', 'string'], 'per_user_fee' => ['nullable', 'string'], 'included_users' => ['nullable', 'integer', 'min:0'],
            'user_tiers' => ['nullable', 'string', 'max:500'], 'is_custom' => ['nullable', 'boolean'], 'active' => ['nullable', 'boolean'], 'position' => ['nullable', 'integer'],
        ]);
        $tiers = null;
        if (! empty($data['user_tiers'])) {
            // "500:0, 2000:0.10, *:0.05" => up_to:fee per user (zł)
            $tiers = collect(explode(',', $data['user_tiers']))->map(function ($p) {
                [$cap, $fee] = array_map('trim', explode(':', $p));

                return ['up_to' => $cap === '*' ? null : (int) $cap, 'fee' => Money::parse($fee)];
            })->values()->all();
        }
        Plan::updateOrCreate(['id' => $data['id'] ?? null], [
            'slug' => $data['slug'], 'name' => $data['name'], 'description' => $data['description'] ?? null,
            'modules' => array_values(array_unique(array_merge($data['modules'] ?? [], Module::standard()))),
            'base_fee' => Money::parse($data['base_fee']), 'per_user_fee' => Money::parse($data['per_user_fee'] ?? '0') ?? 0,
            'included_users' => (int) ($data['included_users'] ?? 0), 'user_tiers' => $tiers,
            'is_custom' => (bool) ($data['is_custom'] ?? false), 'active' => (bool) ($data['active'] ?? false), 'position' => (int) ($data['position'] ?? 0),
        ]);

        return back()->with('ok', 'Pakiet zapisany.');
    }

    public function saveModulePrices(Request $request)
    {
        foreach (Module::values() as $m) {
            if ($request->filled('price.'.$m)) {
                ModulePrice::updateOrCreate(['module' => $m], ['base_fee' => Money::parse($request->input('price.'.$m))]);
            }
        }

        return back()->with('ok', 'Ceny modułów (kompozytor) zapisane.');
    }

    public function saveAddon(Request $request)
    {
        $data = $request->validate(['slug' => ['required', 'alpha_dash'], 'name' => ['required', 'string'], 'monthly_fee' => ['required', 'string'], 'setup_fee' => ['nullable', 'string']]);
        Addon::updateOrCreate(['slug' => $data['slug']], ['name' => $data['name'], 'monthly_fee' => Money::parse($data['monthly_fee']), 'setup_fee' => Money::parse($data['setup_fee'] ?? '0') ?? 0]);

        return back()->with('ok', 'Dodatek zapisany.');
    }

    public function saveCosts(Request $request)
    {
        $data = $request->validate(['period' => ['required', 'date_format:Y-m'], 'marketing_spend' => ['required', 'string'], 'sales_spend' => ['nullable', 'string']]);
        PlatformCost::updateOrCreate(['period' => $data['period']], ['marketing_spend' => Money::parse($data['marketing_spend']), 'sales_spend' => Money::parse($data['sales_spend'] ?? '0') ?? 0]);

        return back()->with('ok', 'Koszty pozyskania zapisane (CAC).');
    }

    public function billing(Request $request)
    {
        $period = $request->query('period', now()->format('Y-m'));

        return view('operator.billing', ['period' => $period, 'periods' => BillingPeriod::with('company')->where('period', $period)->get()]);
    }

    public function generateBilling(Request $request, PricingCalculator $pricing)
    {
        $period = $request->validate(['period' => ['required', 'date_format:Y-m']])['period'];
        $n = $pricing->generatePeriod($period);

        return redirect('/operator/rozliczenia?period='.$period)->with('ok', "Naliczono opłaty dla {$n} sieci.");
    }

    public function markPaid(int $id)
    {
        BillingPeriod::findOrFail($id)->update(['status' => 'PAID', 'paid_at' => now()]);

        return back()->with('ok', 'Oznaczono jako opłacone.');
    }

    public function monitoring()
    {
        return view('operator.monitoring', [
            'messages' => MessageLog::latest('id')->limit(100)->get(),
            'integrations' => IntegrationLog::latest('id')->limit(100)->get(),
        ]);
    }

    public function demos()
    {
        return view('operator.demos', ['demos' => DemoRequest::latest()->get()]);
    }

    public function handleDemo(int $id)
    {
        DemoRequest::findOrFail($id)->update(['handled_at' => now()]);

        return back();
    }

    private function validateCompany(Request $request, ?Company $company): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', Rule::notIn(config('oryvo.reserved_slugs')),
                Rule::unique('companies', 'slug')->ignore($company?->id)],
            'industry' => ['required', 'in:gastro,hotel,beauty,fitness,services'],
            'status' => ['required', 'in:TRIAL,ACTIVE,SUSPENDED,CANCELLED'],
            'plan_id' => ['nullable', 'integer', 'exists:plans,id'],
            'entitled_modules' => ['nullable', 'array'], 'entitled_modules.*' => [Rule::in(Module::values())],
            'base_fee' => ['nullable', 'string'], 'per_user_fee' => ['nullable', 'string'], 'discount_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'addons' => ['nullable', 'array'], 'addons.*' => ['integer', 'exists:addons,id'],
            'contact_email' => ['nullable', 'email'], 'trial_ends_at' => ['nullable', 'date'], 'in_oryvo_app' => ['nullable', 'boolean'],
            'ea_ios_bundle' => ['nullable', 'string', 'max:120'], 'ea_android_package' => ['nullable', 'string', 'max:120'],
            'ea_app_store_url' => ['nullable', 'url'], 'ea_play_url' => ['nullable', 'url'],
        ]);
    }

    private function companyAttributes(array $data): array
    {
        $plan = ! empty($data['plan_id']) ? Plan::find($data['plan_id']) : null;
        $modules = $data['entitled_modules'] ?? ($plan?->modules ?? []);

        return [
            'name' => $data['name'], 'slug' => strtolower($data['slug']), 'industry' => $data['industry'], 'status' => $data['status'],
            'plan_id' => $plan?->id, 'entitled_modules' => array_values(array_unique(array_merge($modules, Module::standard()))),
            'pricing' => array_filter([
                'base_fee' => isset($data['base_fee']) && $data['base_fee'] !== '' ? Money::parse($data['base_fee']) : null,
                'per_user_fee' => isset($data['per_user_fee']) && $data['per_user_fee'] !== '' ? Money::parse($data['per_user_fee']) : null,
                'discount_percent' => $data['discount_percent'] ?? null,
            ], fn ($v) => $v !== null),
            'contact_email' => $data['contact_email'] ?? null, 'trial_ends_at' => $data['trial_ends_at'] ?? null,
            'in_oryvo_app' => (bool) ($data['in_oryvo_app'] ?? true),
        ];
    }
}
