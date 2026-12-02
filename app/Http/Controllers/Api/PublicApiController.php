<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Location;
use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\VoucherDesign;
use App\Models\VoucherTemplate;
use App\Services\Customers\OtpService;
use App\Services\Payments\PaymentService;
use App\Services\Tenancy\Features;
use App\Support\Money;
use Illuminate\Http\Request;

/** Public tenant API: branding/config for white-label apps, shop catalog, orders, OTP login, payment webhooks. */
class PublicApiController extends Controller
{
    private function company(): Company
    {
        return app('tenant');
    }

    public function config()
    {
        $c = $this->company();

        return [
            'tenant_id' => $c->uuid, 'slug' => $c->slug, 'name' => $c->displayName(), 'tagline' => $c->brand('tagline'),
            'colors' => ['primary' => $c->brand('primary_color', '#14232B'), 'accent' => $c->brand('accent_color', '#45D6AF')],
            'logo_url' => $c->brand('logo_path') ? url('/storage/'.$c->brand('logo_path')) : null,
            'icon_url' => $c->brand('icon_path') ? url('/storage/'.$c->brand('icon_path')) : null,
            'in_oryvo_app' => (bool) $c->in_oryvo_app,
            'apps' => [
                'oryvo_app' => $c->in_oryvo_app ? ['ios' => config('oryvo.app.app_store_url'), 'android' => config('oryvo.app.play_store_url')] : null,
                'dedicated' => array_filter(['ios' => $c->setting('enterprise_app.app_store_url'), 'android' => $c->setting('enterprise_app.play_url')]) ?: null,
            ],
            'features' => collect(Features::matrix($c))->map(fn ($m) => ['enabled' => $m['enabled'], 'submodules' => collect($m['submodules'])->map(fn ($s) => $s['enabled'])]),
            'loyalty' => array_intersect_key((array) $c->setting('loyalty', []), array_flip(['mode', 'points_per_pln', 'stamp_threshold', 'stamps_card_size', 'program_name'])),
        ];
    }

    public function templates()
    {
        abort_unless(Features::enabled($this->company(), 'vouchers.online'), 404);

        return VoucherTemplate::forCompany($this->company())->where('active', true)->where('sold_online', true)->where('tax_mode', '!=', 'PROMO')->with('locations')->get()
            ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'description' => $t->description, 'type' => $t->type->value, 'tax_mode' => $t->tax_mode->value,
                'face_value' => $t->face_value, 'amount_options' => $t->amount_options, 'min_amount' => $t->min_amount, 'max_amount' => $t->max_amount,
                'price' => $t->price, 'validity_days' => $t->validity_days, 'scope' => $t->location_scope, 'locations' => $t->locations->pluck('name'),
                'scope_text' => $t->scope_text, 'exclusions' => $t->exclusions_text]);
    }

    public function designs()
    {
        return VoucherDesign::forCompany($this->company())->get()->filter(fn ($d) => $d->isAvailableOn(now()))->values()
            ->map(fn ($d) => ['id' => $d->id, 'name' => $d->name, 'category' => $d->category, 'template_ids' => $d->template_ids, 'is_default' => $d->is_default]);
    }

    public function locations()
    {
        return Location::forCompany($this->company())->where('is_virtual', false)->where('active', true)->get()
            ->map(fn ($l) => ['id' => $l->id, 'name' => $l->name, 'code' => $l->code, 'address' => $l->address, 'city' => $l->city,
                'lat' => $l->lat, 'lng' => $l->lng, 'google_review_url' => Features::enabled($this->company(), 'reviews') ? url('/opinia/lokal/'.$l->id.'?c=app') : null]);
    }

    public function createOrder(Request $request, PaymentService $payments)
    {
        $data = $request->validate(['items' => ['required', 'array', 'min:1', 'max:20'], 'items.*.template_id' => ['required', 'integer'],
            'items.*.amount' => ['nullable', 'integer', 'min:1'], 'items.*.design_id' => ['nullable', 'integer'], 'items.*.recipient_email' => ['nullable', 'email'],
            'items.*.recipient_phone' => ['nullable', 'string'], 'items.*.recipient_name' => ['nullable', 'string', 'max:120'],
            'items.*.dedication' => ['nullable', 'string', 'max:300'], 'items.*.send_at' => ['nullable', 'date'], 'items.*.for_me' => ['nullable', 'boolean'],
            'buyer.email' => ['required', 'email'], 'buyer.name' => ['nullable', 'string'], 'buyer.nip' => ['nullable', 'string'], 'buyer.company' => ['nullable', 'string'],
            'buyer.terms' => ['accepted']]);
        $order = $payments->createOrder($this->company(), $request->user('sanctum'), $data['items'], $data['buyer']);

        return response()->json(['order' => $order->uuid, 'amount' => $order->amount, 'payment_url' => $payments->startPayment($order)], 201);
    }

    public function order(string $uuid)
    {
        $o = Order::forCompany($this->company())->where('uuid', $uuid)->with('vouchers')->firstOrFail();

        return ['order' => $o->uuid, 'status' => $o->status, 'amount' => $o->amount, 'amount_label' => Money::format((int) $o->amount),
            'vouchers' => $o->status === 'PAID' ? $o->vouchers->map(fn ($v) => ['code' => $v->code, 'url' => url('/v/'.$v->public_token)]) : []];
    }

    public function otpRequest(Request $request, OtpService $otp)
    {
        $r = $otp->request(request()->attributes->get('tenant_by_host') ? $this->company() : null, (string) $request->validate(['identifier' => ['required', 'string', 'max:120']])['identifier']);

        return ['sent' => true, 'channel' => $r['channel']];
    }

    /** Verify the code and issue a Sanctum token. The same identity works in every company (ORYVO Core). */
    public function otpVerify(Request $request, OtpService $otp)
    {
        $data = $request->validate(['identifier' => ['required', 'string'], 'code' => ['required', 'digits:6'], 'device_name' => ['nullable', 'string', 'max:60']]);
        $user = $otp->verify($data['identifier'], $data['code'], request()->attributes->get('tenant_by_host') ? $this->company() : null);

        return ['token' => $user->createToken($data['device_name'] ?? 'app', ['customer'])->plainTextToken, 'user' => ['id' => $user->uuid, 'name' => $user->name,
            'email' => $user->email, 'phone' => $user->phone]];
    }

    public function paymentWebhook(Request $request, int $gatewayId, PaymentService $payments)
    {
        $gateway = PaymentGateway::findOrFail($gatewayId);
        abort_if($gateway->provider === 'mock', 404);
        $payments->handleNotification($gateway, $request);
        $ack = $payments->driver($gateway->provider)->acknowledgement();

        return $ack !== null ? response($ack, 200, ['Content-Type' => 'text/plain']) : response()->json(['ok' => true]);
    }
}
