<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Module;
use App\Models\AuditLog;
use App\Models\BillingPeriod;
use App\Models\Domain;
use App\Models\LegalEntity;
use App\Models\PanelUser;
use App\Models\PaymentGateway;
use App\Models\PosConnection;
use App\Services\Audit;
use App\Services\Billing\PricingCalculator;
use App\Services\Payments\PaymentService;
use App\Services\Tenancy\DomainService;
use App\Services\Tenancy\Features;
use App\Services\Wallet\GoogleWalletService;
use App\Support\Hosts;
use App\Support\Qr;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Company settings: branding, modules (level-2 feature flags), gateways, domains, POS, panel users, billing, audit. */
class SettingsController extends PanelController
{
    public function settings()
    {
        $this->requireAdmin();

        $c = $this->company();

        return view('panel.settings.index', [
            'shopUrl' => Hosts::url(Hosts::tenant($c->slug)),
            'venueQr' => $this->locations()->where('is_virtual', false)->map(fn ($l) => ['name' => $l->name,
                'url' => $u = Hosts::url(Hosts::root(), 'c/'.$c->slug.'?l='.$l->id), 'svg' => Qr::svg($u)]),
        ]);
    }

    public function save(Request $request)
    {
        $this->requireAdmin();
        $c = $this->company();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'contact_email' => ['nullable', 'email'],
            'app_name' => ['nullable', 'string', 'max:40'], 'short_name' => ['nullable', 'string', 'max:15'],
            'primary_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'], 'accent_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'tagline' => ['nullable', 'string', 'max:160'], 'logo' => ['nullable', 'image', 'max:2048'], 'icon' => ['nullable', 'image', 'max:2048'],
            'pos_payment_name' => ['nullable', 'string', 'max:40'], 'receipt_regex' => ['nullable', 'string', 'max:120'],
            'sms_sender' => ['nullable', 'string', 'max:11', 'regex:/^[A-Za-z0-9]+$/'], 'shop_terms' => ['nullable', 'string', 'max:20000'],
            'in_ovyly_app' => ['nullable', 'boolean'],
        ]);
        if (! empty($data['receipt_regex']) && @preg_match('#'.$data['receipt_regex'].'#', '') === false) {
            return back()->withInput()->with('error', 'Nieprawidłowe wyrażenie regularne numeru rachunku.');
        }
        $branding = array_merge($c->branding ?? [], array_filter([
            'app_name' => $data['app_name'] ?? null, 'short_name' => $data['short_name'] ?? null, 'primary_color' => $data['primary_color'] ?? null,
            'accent_color' => $data['accent_color'] ?? null, 'tagline' => $data['tagline'] ?? null,
        ], fn ($v) => $v !== null));
        if ($request->hasFile('logo')) {
            $branding['logo_path'] = $request->file('logo')->store('brand/'.$c->id, 'public');
        }
        if ($request->hasFile('icon')) {
            $branding['icon_path'] = $request->file('icon')->store('brand/'.$c->id, 'public');
        }
        $settings = array_merge($c->settings ?? [], [
            'pos_payment_name' => $data['pos_payment_name'] ?? 'Voucher', 'receipt_regex' => $data['receipt_regex'] ?? null,
            'sms_sender' => $data['sms_sender'] ?? null, 'shop_terms' => $data['shop_terms'] ?? null,
        ]);
        $c->update(['name' => $data['name'], 'contact_email' => $data['contact_email'] ?? null, 'branding' => $branding, 'settings' => $settings,
            'in_ovyly_app' => (bool) ($data['in_ovyly_app'] ?? false)]);
        Audit::log($this->ctx($request), 'settings.saved', $c);
        // Cards already saved in Google Wallet keep the class look until the class itself is updated.
        app(GoogleWalletService::class)->syncClasses($c->fresh());

        return back()->with('ok', 'Ustawienia zapisane.');
    }

    public function modules()
    {
        $this->requireAdmin();

        return view('panel.settings.modules', ['matrix' => Features::matrix($this->company())]);
    }

    public function toggleModule(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate(['feature' => ['required', 'string', 'max:40'], 'enabled' => ['required', 'boolean']]);
        $valid = collect(Module::cases())->flatMap(fn ($m) => array_merge([$m->value], array_keys($m->submodules())))->all();
        abort_unless(in_array($data['feature'], $valid, true), 422);
        abort_unless(Features::entitled($this->company(), $data['feature']), 403, 'Moduł nie jest objęty pakietem.');
        Features::setEnabled($this->company(), $data['feature'], (bool) $data['enabled']);
        Audit::log($this->ctx($request), 'feature.toggled', $this->company(), null, $data);

        return back()->with('ok', ($data['enabled'] ? 'Włączono: ' : 'Wyłączono: ').$data['feature'].'. Dane historyczne pozostają nienaruszone.');
    }

    public function gateways()
    {
        $this->requireAdmin();

        return view('panel.settings.gateways', [
            'gateways' => PaymentGateway::forCompany($this->company())->with('legalEntity')->get(),
            'entities' => LegalEntity::forCompany($this->company())->pluck('name', 'id')->all(),
            'providers' => PaymentService::PROVIDERS,
            'webhookBase' => Hosts::url(Hosts::api(), 'v1/webhooks/payments/'),
        ]);
    }

    public function storeGateway(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'legal_entity_id' => ['required', 'integer', Rule::exists('legal_entities', 'id')->where('company_id', $this->company()->id)],
            'provider' => ['required', Rule::in(array_keys(PaymentService::PROVIDERS))], 'sandbox' => ['nullable', 'boolean'],
            'secret_key' => ['nullable', 'string', 'max:300'], 'webhook_secret' => ['nullable', 'string', 'max:300'],
            'merchant_id' => ['nullable', 'string', 'max:40'], 'pos_id' => ['nullable', 'string', 'max:40'], 'crc' => ['nullable', 'string', 'max:80'], 'api_key' => ['nullable', 'string', 'max:120'],
            'client_id' => ['nullable', 'string', 'max:200'], 'client_secret' => ['nullable', 'string', 'max:300'],
            'security_code' => ['nullable', 'string', 'max:120'], 'tpay_merchant_id' => ['nullable', 'string', 'max:40'],
            'payu_pos_id' => ['nullable', 'string', 'max:40'], 'payu_client_id' => ['nullable', 'string', 'max:80'],
            'payu_client_secret' => ['nullable', 'string', 'max:200'], 'second_key' => ['nullable', 'string', 'max:200'],
        ]);
        if ($data['provider'] === 'payu') {
            $data['pos_id'] = $data['payu_pos_id'] ?? null;
            $data['client_id'] = $data['payu_client_id'] ?? null;
            $data['client_secret'] = $data['payu_client_secret'] ?? null;
        }
        if ($data['provider'] === 'tpay') {
            $data['merchant_id'] = $data['tpay_merchant_id'] ?? null;
        }
        $required = ['stripe' => ['secret_key', 'webhook_secret'], 'przelewy24' => ['merchant_id', 'pos_id', 'crc', 'api_key'],
            'tpay' => ['client_id', 'client_secret', 'merchant_id', 'security_code'],
            'payu' => ['pos_id', 'client_id', 'client_secret', 'second_key']][$data['provider']] ?? [];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                return back()->withInput()->with('error', 'Uzupełnij dane dostępowe bramki: '.$field.'.');
            }
        }
        $creds = array_filter(array_intersect_key($data, array_flip(['secret_key', 'webhook_secret', 'merchant_id', 'pos_id', 'crc', 'api_key', 'client_id', 'client_secret', 'security_code', 'second_key'])));
        PaymentGateway::forCompany($this->company())->update(['active' => false]);
        PaymentGateway::create(['company_id' => $this->company()->id, 'legal_entity_id' => $data['legal_entity_id'], 'provider' => $data['provider'],
            'credentials' => $creds, 'sandbox' => (bool) ($data['sandbox'] ?? false), 'active' => true]);
        Audit::log($this->ctx($request), 'gateway.saved', null, null, ['provider' => $data['provider']]);

        return back()->with('ok', 'Bramka zapisana i aktywna. Środki trafiają bezpośrednio na konto wybranej spółki.');
    }

    public function domains()
    {
        $this->requireAdmin();

        return view('panel.settings.domains', ['domains' => Domain::forCompany($this->company())->get(),
            'subdomain' => Hosts::tenant($this->company()->slug), 'cname' => config('ovyly.cname_target'),
            'hasAddon' => $this->company()->addons()->where('slug', 'custom_domain')->exists()]);
    }

    public function storeDomain(Request $request, DomainService $svc)
    {
        $this->requireAdmin();
        $svc->add($this->company(), (string) $request->validate(['hostname' => ['required', 'string', 'max:253']])['hostname']);

        return back()->with('ok', 'Domena dodana. Ustaw rekord CNAME i kliknij „Sprawdź”.');
    }

    public function verifyDomain(int $id, DomainService $svc)
    {
        $d = $svc->verify(Domain::forCompany($this->company())->findOrFail($id));

        return back()->with($d->status === 'ACTIVE' ? 'ok' : 'error', $d->status === 'ACTIVE' ? 'Domena aktywna.' : ($d->last_error ?? 'Weryfikacja nieudana.'));
    }

    public function deleteDomain(int $id, DomainService $svc)
    {
        $this->requireAdmin();
        $svc->remove(Domain::forCompany($this->company())->findOrFail($id));

        return back()->with('ok', 'Domena odłączona.');
    }

    public function integrations()
    {
        $this->requireAdmin();

        return view('panel.settings.integrations', ['connections' => PosConnection::forCompany($this->company())->with('location')->get(),
            'locations' => $this->locations()->where('is_virtual', false)]);
    }

    public function storeIntegration(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate(['location_id' => ['required', 'integer'], 'provider' => ['required', 'in:mock'],
            'api_url' => ['nullable', 'url'], 'api_key' => ['nullable', 'string', 'max:200']]);
        $loc = $this->location((int) $data['location_id']);
        PosConnection::updateOrCreate(['location_id' => $loc->id, 'provider' => $data['provider']], [
            'company_id' => $this->company()->id, 'active' => true,
            'credentials' => array_filter(['api_url' => $data['api_url'] ?? null, 'api_key' => $data['api_key'] ?? null]),
        ]);

        return back()->with('ok', 'Połączenie zapisane.');
    }

    public function users()
    {
        $this->requireAdmin();

        return view('panel.settings.users', ['users' => PanelUser::where('company_id', $this->company()->id)->with('locations')->orderBy('name')->get(),
            'locations' => $this->locations()]);
    }

    public function storeUser(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'unique:panel_users,email'],
            'role' => ['required', 'in:ADMIN,MANAGER'], 'password' => ['required', 'string', 'min:10'], 'locations' => ['nullable', 'array'], 'locations.*' => ['integer']]);
        $u = PanelUser::create(['name' => $data['name'], 'email' => strtolower($data['email']), 'role' => $data['role'], 'password' => $data['password'], 'company_id' => $this->company()->id]);
        $u->locations()->sync($this->locations()->pluck('id')->intersect($data['locations'] ?? [])->all());
        Audit::log($this->ctx($request), 'panel_user.created', $u);

        return back()->with('ok', 'Użytkownik dodany.');
    }

    public function updateUser(Request $request, int $id)
    {
        $this->requireAdmin();
        $u = PanelUser::where('company_id', $this->company()->id)->findOrFail($id);
        abort_if($u->role === PanelUser::OWNER && ! $this->user()->isSuperAdmin() && $this->user()->id !== $u->id, 403);
        $data = $request->validate(['locations' => ['nullable', 'array'], 'locations.*' => ['integer'], 'blocked' => ['nullable', 'boolean']]);
        $u->locations()->sync($this->locations()->pluck('id')->intersect($data['locations'] ?? [])->all());
        if ($u->id !== $this->user()->id) {
            $u->update(['blocked_at' => ! empty($data['blocked']) ? now() : null]);
        }
        Audit::log($this->ctx($request), 'panel_user.updated', $u);

        return back()->with('ok', 'Zapisano.');
    }

    public function billing(PricingCalculator $pricing)
    {
        $this->requireAdmin();

        return view('panel.settings.billing', [
            'quote' => $pricing->quote($this->company()),
            'registered' => $pricing->registeredUsers($this->company()),
            'periods' => BillingPeriod::forCompany($this->company())->orderByDesc('period')->limit(24)->get(),
        ]);
    }

    public function audit(Request $request)
    {
        $this->requireAdmin();
        $q = AuditLog::where('company_id', $this->company()->id)->with('location', 'staffMember')->orderByDesc('id');
        if ($a = $request->query('action')) {
            $q->where('action', 'like', $a.'%');
        }

        return view('panel.settings.audit', ['logs' => $q->paginate(60)->withQueryString()]);
    }
}
