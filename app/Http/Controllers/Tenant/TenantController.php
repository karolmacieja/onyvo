<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingResource;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\Contest;
use App\Models\ContestEntry;
use App\Models\Location;
use App\Models\Order;
use App\Models\PushSubscription;
use App\Models\ReviewInvitation;
use App\Models\Reward;
use App\Models\StaffMember;
use App\Models\User;
use App\Models\UserReward;
use App\Models\Voucher;
use App\Models\VoucherDesign;
use App\Models\VoucherTemplate;
use App\Services\Bookings\BookingService;
use App\Services\Customers\CustomerDirectory;
use App\Services\Customers\OtpService;
use App\Services\Loyalty\ContestService;
use App\Services\Loyalty\DynamicToken;
use App\Services\Loyalty\LoyaltyService;
use App\Services\Loyalty\MissionEngine;
use App\Services\Notifications\PushService;
use App\Services\Payments\PaymentService;
use App\Services\Reviews\ReviewService;
use App\Services\Staff\EmployeeBenefits;
use App\Services\Tenancy\Features;
use App\Services\Vouchers\VoucherOwnership;
use App\Services\Vouchers\VoucherRenderer;
use App\Services\Wallet\AppleWalletService;
use App\Services\Wallet\GoogleWalletService;
use App\Support\Money;
use App\Support\Qr;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Tenant host ({slug}.{root} or custom domain): voucher shop + OVYLY App Individual (PWA) for the guests of ONE
 * company. Full white-label (brand, manifest, service worker per origin).
 */
class TenantController extends Controller
{
    private function company(): Company
    {
        return app('tenant');
    }

    private function user(): ?User
    {
        return Auth::guard('customer')->user();
    }

    private function membership(): CompanyMembership
    {
        return app(CustomerDirectory::class)->ensureMembership($this->user(), $this->company(), null, 'pwa');
    }

    private function feature(string $f): void
    {
        abort_unless(Features::enabled($this->company(), $f), 404);
    }

    public function home()
    {
        $c = $this->company();
        $m = $this->user()?->membershipFor($c);

        return view('tenant.home', [
            'm' => $m, 'f' => fn ($x) => Features::enabled($c, $x),
            'templates' => Features::enabled($c, 'vouchers.online') ? VoucherTemplate::forCompany($c)->where('active', true)->where('sold_online', true)->where('tax_mode', '!=', 'PROMO')->limit(3)->get() : collect(),
            'locations' => Location::forCompany($c)->where('is_virtual', false)->where('active', true)->get(),
        ]);
    }

    public function manifest()
    {
        $c = $this->company();
        $icon = $c->brand('icon_path') ? '/storage/'.$c->brand('icon_path') : null;

        return response()->json([
            'name' => $c->displayName(), 'short_name' => $c->brand('short_name') ?: mb_substr($c->displayName(), 0, 12),
            'start_url' => '/?source=pwa', 'scope' => '/', 'display' => 'standalone',
            'background_color' => $c->brand('primary_color', '#14232B'), 'theme_color' => $c->brand('primary_color', '#14232B'),
            'icons' => $icon ? [['src' => $icon, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable']]
                : [['src' => '/icons/ovyly-192.png', 'sizes' => '192x192', 'type' => 'image/png'], ['src' => '/icons/ovyly-512.png', 'sizes' => '512x512', 'type' => 'image/png']],
        ])->header('Content-Type', 'application/manifest+json');
    }

    public function serviceWorker()
    {
        return response(view('tenant.sw')->render(), 200, ['Content-Type' => 'application/javascript', 'Service-Worker-Allowed' => '/', 'Cache-Control' => 'no-cache']);
    }

    // --- shop ---------------------------------------------------------------------------------------------------------

    public function shop()
    {
        $this->feature('vouchers.online');
        $c = $this->company();

        return view('tenant.shop', [
            'templates' => VoucherTemplate::forCompany($c)->where('active', true)->where('sold_online', true)->where('tax_mode', '!=', 'PROMO')->with('locations')->orderBy('position')->get(),
            'designs' => VoucherDesign::forCompany($c)->get()->filter(fn ($d) => $d->isAvailableOn(now()))->values(),
            'renderer' => app(VoucherRenderer::class),
            'gateway' => app(PaymentService::class)->activeGateway($c),
        ]);
    }

    public function designPreview(Request $request, int $id, VoucherRenderer $renderer)
    {
        $this->feature('vouchers.online');
        $design = VoucherDesign::forCompany($this->company())->findOrFail($id);
        abort_unless($design->isAvailableOn(now()), 404);

        return response($renderer->html($this->company(), $design, null, [
            'amount' => mb_substr((string) $request->query('amount', '200,00 zł'), 0, 30),
            'dedication' => mb_substr((string) $request->query('dedication', ''), 0, 300),
            'recipient' => mb_substr((string) $request->query('recipient', ''), 0, 60),
            'code' => 'XXXX-XXXX-XXXX',
        ]));
    }

    public function order(Request $request, PaymentService $payments)
    {
        $data = $request->validate([
            'template_id' => ['required', 'integer'], 'amount' => ['nullable', 'string', 'max:20'], 'design_id' => ['nullable', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:10'], 'recipient_name' => ['nullable', 'string', 'max:120'],
            'recipient_email' => ['nullable', 'email'], 'recipient_phone' => ['nullable', 'string', 'max:20'], 'dedication' => ['nullable', 'string', 'max:300'],
            'send_at' => ['nullable', 'date', 'after:now'], 'for_me' => ['nullable', 'boolean'],
            'buyer_email' => ['required', 'email'], 'buyer_name' => ['nullable', 'string', 'max:120'], 'buyer_nip' => ['nullable', 'string', 'max:20'],
            'buyer_company' => ['nullable', 'string', 'max:160'], 'terms' => ['accepted'],
        ]);
        $item = [
            'template_id' => (int) $data['template_id'], 'amount' => Money::parse($data['amount'] ?? null), 'design_id' => $data['design_id'] ?? null,
            'recipient_name' => $data['recipient_name'] ?? null, 'recipient_email' => $data['recipient_email'] ?? null, 'recipient_phone' => $data['recipient_phone'] ?? null,
            'dedication' => $data['dedication'] ?? null, 'send_at' => $data['send_at'] ?? null, 'for_me' => (bool) ($data['for_me'] ?? false),
        ];
        $order = $payments->createOrder($this->company(), $this->user(), array_fill(0, (int) ($data['quantity'] ?? 1), $item), [
            'email' => $data['buyer_email'], 'name' => $data['buyer_name'] ?? null, 'nip' => $data['buyer_nip'] ?? null,
            'company' => $data['buyer_company'] ?? null, 'terms' => true,
        ]);

        return redirect()->away($payments->startPayment($order));
    }

    public function orderStatus(string $uuid)
    {
        $order = Order::forCompany($this->company())->where('uuid', $uuid)->with('vouchers')->firstOrFail();

        return view('tenant.order', ['order' => $order]);
    }

    public function mockPayment(string $uuid)
    {
        $order = Order::forCompany($this->company())->where('uuid', $uuid)->firstOrFail();
        abort_unless($order->gateway?->provider === 'mock', 404);

        return view('tenant.mock-payment', ['order' => $order]);
    }

    public function mockPaymentSubmit(Request $request, string $uuid, PaymentService $payments)
    {
        $order = Order::forCompany($this->company())->where('uuid', $uuid)->firstOrFail();
        abort_unless($order->gateway?->provider === 'mock', 404);
        $request->merge(['order' => $order->uuid]);
        $payments->handleNotification($order->gateway, $request);

        return redirect('/sklep/zamowienie/'.$order->uuid);
    }

    public function terms()
    {
        return view('tenant.terms');
    }

    // --- digital voucher ----------------------------------------------------------------------------------------------

    public function voucher(string $token, VoucherRenderer $renderer)
    {
        $v = Voucher::forCompany($this->company())->where('public_token', $token)->with('transactions', 'design')->firstOrFail();
        abort_if($v->visible_from && $v->visible_from->isFuture() && $v->owner_user_id !== $this->user()?->id, 404);

        return view('tenant.voucher', ['v' => $v, 'html' => $renderer->html($this->company(), $v->design, $v),
            'qr' => Qr::svg('OVYLY:V:'.$v->code_normalized), 'canClaim' => $this->user() && ! $v->owner_user_id,
            'wallet' => ['apple' => AppleWalletService::configured(), 'google' => GoogleWalletService::configured()]]);
    }

    /** Employee card on the phone (secret link from the panel; a new card invalidates it). */
    public function employeeCard(string $token, EmployeeBenefits $benefits)
    {
        abort_unless(Features::enabled($this->company(), 'staff'), 404);
        $e = StaffMember::forCompany($this->company())->where('card_token', $token)->whereNotNull('card_code')->where('active', true)->with('group')->firstOrFail();

        return response()->view('tenant.employee-card', ['e' => $e, 'qr' => Qr::svg($e->cardQrPayload()), 'duty' => $benefits->dutyToday($e),
            'discountUsed' => $benefits->discountUsed($e)])->header('X-Robots-Tag', 'noindex')->header('Referrer-Policy', 'no-referrer');
    }

    public function voucherPdf(string $token, VoucherRenderer $renderer)
    {
        $v = Voucher::forCompany($this->company())->where('public_token', $token)->firstOrFail();
        abort_if($v->visible_from && $v->visible_from->isFuture(), 404);

        return response($renderer->pdf($v), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="voucher.pdf"']);
    }

    // --- auth -------------------------------------------------------------------------------------------------------------

    public function loginForm()
    {
        return view('tenant.login', ['step' => session('otp_identifier') ? 'code' : 'start']);
    }

    public function requestCode(Request $request, OtpService $otp)
    {
        $id = (string) $request->validate(['identifier' => ['required', 'string', 'max:120']])['identifier'];
        $r = $otp->request($this->company(), $id);
        $request->session()->put('otp_identifier', $r['identifier']);

        return redirect('/logowanie')->with('info', $r['channel'] === 'sms' ? 'Wysłaliśmy SMS z kodem.' : 'Wysłaliśmy e-mail z kodem.');
    }

    public function verifyCode(Request $request, OtpService $otp, CustomerDirectory $customers)
    {
        $data = $request->validate(['code' => ['required', 'digits:6'], 'consent_terms' => ['accepted'], 'consent_email' => ['nullable', 'boolean'], 'consent_sms' => ['nullable', 'boolean']]);
        $user = $otp->verify((string) $request->session()->get('otp_identifier'), $data['code'], $this->company());
        $m = $customers->ensureMembership($user, $this->company(), null, 'pwa');
        $customers->setConsents($m, ['terms' => true, 'email' => (bool) ($data['consent_email'] ?? false), 'sms' => (bool) ($data['consent_sms'] ?? false)], 'pwa', $request->ip());
        Auth::guard('customer')->login($user, true);
        $request->session()->forget('otp_identifier');
        $request->session()->regenerate();

        return redirect()->intended('/karta');
    }

    public function resetLogin(Request $request)
    {
        $request->session()->forget('otp_identifier');

        return redirect('/logowanie');
    }

    public function logout(Request $request)
    {
        Auth::guard('customer')->logout();
        $request->session()->invalidate();

        return redirect('/');
    }

    // --- loyalty card & rewards -----------------------------------------------------------------------------------------

    public function card(MissionEngine $missions)
    {
        $m = $this->membership();
        $user = $this->user();

        return view('tenant.card', ['m' => $m, 'user' => $user, 'qr' => Qr::svg('OVYLY:C:'.$user->card_token),
            'rules' => app(LoyaltyService::class)->rules($this->company()),
            'wallet' => ['apple' => AppleWalletService::configured() && Features::enabled($this->company(), 'rewards.wallet'),
                'google' => GoogleWalletService::configured() && Features::enabled($this->company(), 'rewards.wallet')]]);
    }

    public function rewards()
    {
        $this->feature('rewards');
        $m = $this->membership();

        return view('tenant.rewards', ['m' => $m,
            'catalog' => Reward::forCompany($this->company())->where('active', true)->with('locations')->orderBy('cost_points')->get(),
            'mine' => UserReward::where('company_membership_id', $m->id)->where('status', 'AVAILABLE')->with('reward.locations', 'onlyLocation')->get()]);
    }

    /** Dynamic 60 s QR to pick up a reward (R = from catalog for points, U = already granted). */
    public function rewardCode(string $target)
    {
        $this->feature('rewards');
        $m = $this->membership();
        abort_unless(preg_match('/^[RU]\d+$/', $target), 404);
        if ($target[0] === 'R') {
            $reward = Reward::forCompany($this->company())->where('active', true)->findOrFail((int) substr($target, 1));
            abort_if(($reward->cost_points && $m->points_balance < $reward->cost_points) || ($reward->cost_stamps && $m->stamps_balance < $reward->cost_stamps), 422, 'Za mało punktów.');
            $label = $reward->name;
            $scope = $reward->locationLabel();
        } else {
            $ur = UserReward::where('company_membership_id', $m->id)->where('status', 'AVAILABLE')->with('reward.locations', 'onlyLocation')->findOrFail((int) substr($target, 1));
            $label = $ur->reward->name;
            $scope = $ur->onlyLocation ? 'Tylko w: '.$ur->onlyLocation->name : $ur->reward->locationLabel();
        }

        return view('tenant.reward-code', ['target' => $target, 'label' => $label, 'scope' => $scope]);
    }

    public function token(Request $request)
    {
        $target = (string) $request->query('target', 'P');
        abort_unless(preg_match('/^(P|[RU]\d+)$/', $target), 422);
        $m = $this->membership();
        $t = DynamicToken::issue($m->user_id, $m->company_id, $target);

        return response()->json($t + ['qr' => Qr::svg($t['token'])])->header('Cache-Control', 'no-store');
    }

    public function missions(MissionEngine $engine)
    {
        $this->feature('rewards.missions');

        return view('tenant.missions', ['missions' => $engine->overview($this->membership())]);
    }

    public function contests()
    {
        $this->feature('rewards.contests');
        $m = $this->membership();

        return view('tenant.contests', ['contests' => Contest::forCompany($this->company())->whereIn('status', ['ACTIVE', 'FINISHED'])->where('ends_at', '>', now()->subDays(30))->latest('starts_at')->get(),
            'entries' => ContestEntry::where('company_membership_id', $m->id)->get()->keyBy('contest_id')]);
    }

    public function joinContest(int $id, ContestService $contests)
    {
        $this->feature('rewards.contests');
        $contests->join(Contest::forCompany($this->company())->findOrFail($id), $this->membership());

        return back()->with('ok', 'Bierzesz udział w konkursie. Powodzenia!');
    }

    // --- my vouchers ------------------------------------------------------------------------------------------------------

    public function myVouchers()
    {
        $this->feature('vouchers');

        return view('tenant.my-vouchers', ['vouchers' => Voucher::forCompany($this->company())->where('owner_user_id', $this->user()->id)->latest()->get()]);
    }

    public function claim(Request $request, VoucherOwnership $ownership)
    {
        $this->feature('vouchers');
        $v = $ownership->claim($this->company(), $this->user(), (string) $request->validate(['code' => ['required', 'string', 'max:64']])['code']);

        return redirect('/v/'.$v->public_token)->with('ok', 'Voucher przypisany do Twojego konta.');
    }

    public function transfer(Request $request, int $id, VoucherOwnership $ownership)
    {
        $this->feature('vouchers');
        $v = Voucher::forCompany($this->company())->findOrFail($id);
        $ownership->transfer($this->company(), $this->user(), $v, (string) $request->validate(['recipient' => ['required', 'string', 'max:120']])['recipient']);

        return redirect('/vouchery')->with('ok', 'Voucher przekazany. Znajomy otrzymał wiadomość z kodem.');
    }

    // --- consents & account --------------------------------------------------------------------------------------------------

    /** "Konto" tab: account menu for members, sign-in prompt and public links for guests. */
    public function account()
    {
        $user = Auth::guard('customer')->user();

        return view('tenant.account', ['me' => $user, 'm' => $user ? $this->membership() : null]);
    }

    public function consents()
    {
        return view('tenant.consents', ['m' => $this->membership()]);
    }

    public function saveConsents(Request $request, CustomerDirectory $customers)
    {
        $data = $request->validate(['email' => ['nullable', 'boolean'], 'sms' => ['nullable', 'boolean'], 'push' => ['nullable', 'boolean'], 'name' => ['nullable', 'string', 'max:120']]);
        $customers->setConsents($this->membership(), ['email' => (bool) ($data['email'] ?? false), 'sms' => (bool) ($data['sms'] ?? false), 'push' => (bool) ($data['push'] ?? false)], 'pwa', $request->ip());
        if (! empty($data['name'])) {
            $this->user()->update(['name' => $data['name']]);
        }

        return back()->with('ok', 'Zapisano. Zgody dotyczą wyłącznie '.$this->company()->displayName().'.');
    }

    /** Leave this company's program: consents withdrawn, membership marked LEFT (other companies unaffected). */
    public function leave(Request $request, CustomerDirectory $customers)
    {
        $m = $this->membership();
        $customers->setConsents($m, ['email' => false, 'sms' => false, 'push' => false], 'pwa', $request->ip());
        $m->update(['status' => 'LEFT', 'tags' => null, 'crm_note' => null, 'birthday' => null]);
        PushSubscription::where('user_id', $m->user_id)->where('company_id', $m->company_id)->delete();
        Auth::guard('customer')->logout();

        return redirect('/')->with('ok', 'Opuściłeś program. Twoje dane w innych sieciach pozostają bez zmian.');
    }

    public function pushSubscribe(Request $request, PushService $push)
    {
        $data = $request->validate(['endpoint' => ['required', 'url'], 'keys.p256dh' => ['required', 'string'], 'keys.auth' => ['required', 'string']]);
        $push->subscribe($this->user()->id, $this->company(), $data);
        app(CustomerDirectory::class)->setConsents($this->membership(), ['push' => true], 'pwa', $request->ip());

        return response()->json(['ok' => true]);
    }

    // --- wallet ----------------------------------------------------------------------------------------------------------------

    public function appleWallet(string $kind, ?string $token = null)
    {
        abort_unless(AppleWalletService::configured(), 404);
        $svc = app(AppleWalletService::class);
        $data = $kind === 'karta' ? $svc->forMembership($this->membership()->load('user', 'company'))
            : $svc->forVoucher(Voucher::forCompany($this->company())->where('public_token', $token)->firstOrFail());

        return response($data, 200, ['Content-Type' => 'application/vnd.apple.pkpass', 'Content-Disposition' => 'attachment; filename="'.$kind.'.pkpass"']);
    }

    public function googleWallet(string $kind, ?string $token = null)
    {
        abort_unless(GoogleWalletService::configured(), 404);
        $svc = app(GoogleWalletService::class);

        return redirect()->away($kind === 'karta' ? $svc->membershipLink($this->membership()->load('user', 'company'))
            : $svc->voucherLink(Voucher::forCompany($this->company())->where('public_token', $token)->firstOrFail()));
    }

    // --- reviews, contact, locations ------------------------------------------------------------------------------------------

    public function locations()
    {
        return view('tenant.locations', ['locations' => Location::forCompany($this->company())->where('is_virtual', false)->where('active', true)->get(),
            'reviews' => Features::enabled($this->company(), 'reviews')]);
    }

    public function reviewLocation(Request $request, int $id, ReviewService $reviews)
    {
        $this->feature('reviews');
        $loc = Location::forCompany($this->company())->findOrFail($id);
        $channel = in_array($request->query('c'), ['print', 'pwa', 'app'], true) ? $request->query('c') : 'pwa';
        $url = $reviews->directClick($this->company(), $loc, $channel) ?? abort(404);

        return redirect()->away($url);
    }

    public function reviewInvitation(string $token, ReviewService $reviews)
    {
        $inv = ReviewInvitation::forCompany($this->company())->where('token', $token)->with('location', 'company')->firstOrFail();

        return redirect()->away($reviews->click($inv));
    }

    public function contactForm(int $locationId)
    {
        return view('tenant.contact', ['location' => Location::forCompany($this->company())->findOrFail($locationId)]);
    }

    public function contact(Request $request, int $locationId, ReviewService $reviews)
    {
        $loc = Location::forCompany($this->company())->findOrFail($locationId);
        $data = $request->validate(['message' => ['required', 'string', 'max:5000'], 'contact' => ['nullable', 'string', 'max:160'], 'website' => ['prohibited']]);
        $reviews->feedback($this->company(), $loc, $this->user()?->id, $data['contact'] ?? null, $data['message']);

        return redirect('/lokale')->with('ok', 'Dziękujemy! Wiadomość trafiła do managera lokalu.');
    }

    // --- bookings -----------------------------------------------------------------------------------------------------------------

    public function bookingForm(Request $request, BookingService $svc)
    {
        $this->feature('bookings');
        $date = Carbon::parse($request->query('date', now()->toDateString()));
        $resources = BookingResource::forCompany($this->company())->where('active', true)->with('location')->get();

        return view('tenant.bookings', ['date' => $date, 'resources' => $resources, 'slots' => $resources->mapWithKeys(fn ($r) => [$r->id => $svc->freeSlots($r, $date)])]);
    }

    public function book(Request $request, BookingService $svc)
    {
        $this->feature('bookings');
        $data = $request->validate(['resource_id' => ['required', 'integer'], 'date' => ['required', 'date'], 'time' => ['required', 'date_format:H:i'],
            'name' => ['required', 'string', 'max:120'], 'phone' => ['required', 'string', 'max:20'], 'email' => ['nullable', 'email'],
            'party_size' => ['required', 'integer', 'min:1'], 'note' => ['nullable', 'string', 'max:500']]);
        $resource = BookingResource::forCompany($this->company())->findOrFail($data['resource_id']);
        $b = $svc->book($this->company(), $resource, Carbon::parse($data['date'].' '.$data['time']), $data, $this->user());

        return redirect('/rezerwacja/'.$b->manage_token)->with('ok', $b->status === 'CONFIRMED' ? 'Rezerwacja potwierdzona.' : 'Rezerwacja przyjęta — potwierdzimy ją SMS-em.');
    }

    public function booking(string $token)
    {
        $b = Booking::forCompany($this->company())->where('manage_token', $token)->with('location', 'resource')->firstOrFail();

        return view('tenant.booking', ['b' => $b, 'cancelHours' => (int) $this->company()->setting('bookings.cancel_hours', 2)]);
    }

    public function cancelBooking(string $token, BookingService $svc)
    {
        $b = Booking::forCompany($this->company())->where('manage_token', $token)->firstOrFail();
        $svc->cancelByGuest($b);

        return back()->with('ok', 'Rezerwacja odwołana.');
    }
}
