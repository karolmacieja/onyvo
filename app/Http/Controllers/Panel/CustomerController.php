<?php

namespace App\Http\Controllers\Panel;

use App\Models\CompanyMembership;
use App\Models\ConsentLog;
use App\Models\Contest;
use App\Models\CustomerEvent;
use App\Models\LoyaltyCard;
use App\Models\Reward;
use App\Models\VoucherTemplate;
use App\Services\Audit;
use App\Services\Crm\Segments;
use App\Services\Loyalty\ContestService;
use App\Services\Loyalty\LoyaltyService;
use App\Services\Loyalty\MissionEngine;
use App\Services\Tenancy\Features;
use App\Support\Codes;
use App\Support\Money;
use Illuminate\Http\Request;

/** Customers (CRM view of memberships), loyalty rules, manual awards, contests and physical cards. */
class CustomerController extends PanelController
{
    public function index(Request $request, Segments $segments)
    {
        $q = CompanyMembership::forCompany($this->company())->with('user')->latest('last_visit_at');
        if ($s = trim((string) $request->query('q'))) {
            $q->whereHas('user', fn ($u) => $u->where('email', 'like', "%{$s}%")->orWhere('phone', 'like', '%'.preg_replace('/\D/', '', $s).'%')->orWhere('name', 'like', "%{$s}%"));
        }
        if ($tag = $request->query('tag')) {
            $q->whereJsonContains('tags', $tag);
        }
        $rfm = Features::enabled($this->company(), 'crm') ? $segments->rfm($this->company())->keyBy('membership_id') : collect();
        if ($seg = $request->query('segment')) {
            $q->whereIn('id', $rfm->where('segment', $seg)->keys());
        }

        return view('panel.customers.index', [
            'members' => $q->paginate(40)->withQueryString(), 'rfm' => $rfm,
            'rewards' => Reward::forCompany($this->company())->where('active', true)->get(),
            'promoTemplates' => VoucherTemplate::forCompany($this->company())->where('tax_mode', 'PROMO')->where('active', true)->get(),
        ]);
    }

    public function show(int $id, MissionEngine $missions)
    {
        $m = CompanyMembership::forCompany($this->company())->with(['user', 'rewards.reward', 'cards'])->findOrFail($id);
        $events = CustomerEvent::forCompany($this->company())->where('user_id', $m->user_id)->with('location')->latest('occurred_at')->limit(100)->get();
        $vouchers = $this->company()->vouchers()->where('owner_user_id', $m->user_id)->latest()->get();
        $consents = ConsentLog::where('company_membership_id', $m->id)->latest('id')->get();

        return view('panel.customers.show', [
            'm' => $m, 'events' => $events, 'vouchers' => $vouchers, 'consents' => $consents,
            'missions' => Features::enabled($this->company(), 'rewards.missions') ? $missions->overview($m) : [],
            'rewards' => Reward::forCompany($this->company())->where('active', true)->get(),
            'locations' => $this->locations()->where('is_virtual', false),
            'promoTemplates' => VoucherTemplate::forCompany($this->company())->where('tax_mode', 'PROMO')->where('active', true)->get(),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $m = CompanyMembership::forCompany($this->company())->findOrFail($id);
        $data = $request->validate(['tags' => ['nullable', 'string', 'max:300'], 'crm_note' => ['nullable', 'string', 'max:2000'],
            'birthday' => ['nullable', 'date'], 'status' => ['required', 'in:ACTIVE,BLOCKED']]);
        $m->update(['tags' => $data['tags'] ? array_values(array_filter(array_map('trim', explode(',', $data['tags'])))) : null,
            'crm_note' => $data['crm_note'] ?? null, 'birthday' => $data['birthday'] ?? null, 'status' => $data['status']]);
        Audit::log($this->ctx($request), 'customer.updated', $m);

        return back()->with('ok', 'Zapisano.');
    }

    /** Manual award to one or many customers: reward / points / voucher, with a mandatory reason. */
    public function award(Request $request, LoyaltyService $loyalty)
    {
        $data = $request->validate([
            'members' => ['required', 'array', 'min:1'], 'members.*' => ['integer'],
            'kind' => ['required', 'in:points,reward,voucher'], 'reason' => ['required', 'string', 'max:250'],
            'points' => ['nullable', 'integer'], 'reward_id' => ['nullable', 'integer'], 'location_id' => ['nullable', 'integer'],
            'template_id' => ['nullable', 'integer'], 'valid_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);
        if (! empty($data['location_id'])) {
            $this->location((int) $data['location_id']);
        }
        $n = $loyalty->manualAward($this->ctx($request, $this->company()->onlineLocation()), $data['members'], $data['kind'], $data, $data['reason']);

        return back()->with('ok', "Przyznano ({$n}).");
    }

    public function rules()
    {
        $this->requireAdmin();

        return view('panel.loyalty.rules', ['rules' => app(LoyaltyService::class)->rules($this->company())]);
    }

    public function saveRules(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate(['mode' => ['required', 'in:POINTS,STAMPS,BOTH'], 'points_per_pln' => ['required', 'integer', 'min:0', 'max:100'],
            'stamp_threshold' => ['required', 'string', 'max:20'], 'stamps_card_size' => ['required', 'integer', 'min:1', 'max:30'],
            'welcome_points' => ['required', 'integer', 'min:0', 'max:100000'], 'program_name' => ['nullable', 'string', 'max:60']]);
        $data['stamp_threshold'] = Money::parse($data['stamp_threshold']) ?? 0;
        $settings = $this->company()->settings ?? [];
        $settings['loyalty'] = $data;
        $this->company()->update(['settings' => $settings]);
        Audit::log($this->ctx($request), 'loyalty.rules_saved', $this->company(), null, $data);

        return back()->with('ok', 'Zasady programu zapisane.');
    }

    public function contests()
    {
        $this->requireAdmin();

        return view('panel.loyalty.contests', [
            'contests' => Contest::forCompany($this->company())->withCount('entries')->latest()->get(),
            'rewards' => Reward::forCompany($this->company())->pluck('name', 'id')->all(),
            'templates' => VoucherTemplate::forCompany($this->company())->where('tax_mode', 'PROMO')->pluck('name', 'id')->all(),
        ]);
    }

    public function storeContest(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'rules' => ['nullable', 'string', 'max:5000'], 'mode' => ['required', 'in:DRAW,RANKING'],
            'entry_rule' => ['required', 'in:OPT_IN,VISITS,SPEND'], 'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at'],
            'winners_count' => ['required', 'integer', 'min:1', 'max:100'], 'prize_kind' => ['required', 'in:REWARD,VOUCHER,POINTS'],
            'prize_reward_id' => ['nullable', 'integer'], 'prize_voucher_template_id' => ['nullable', 'integer'], 'prize_points' => ['nullable', 'integer', 'min:1'],
        ]);
        if ($data['prize_kind'] === 'REWARD' && ! Reward::forCompany($this->company())->whereKey($data['prize_reward_id'] ?? 0)->exists()
            || $data['prize_kind'] === 'VOUCHER' && ! VoucherTemplate::forCompany($this->company())->whereKey($data['prize_voucher_template_id'] ?? 0)->exists()
            || $data['prize_kind'] === 'POINTS' && empty($data['prize_points'])) {
            return back()->withInput()->with('error', 'Uzupełnij nagrodę konkursową.');
        }
        Contest::create($data + ['company_id' => $this->company()->id, 'status' => 'ACTIVE']);

        return back()->with('ok', 'Konkurs utworzony.');
    }

    public function contest(int $id)
    {
        $contest = Contest::forCompany($this->company())->with(['entries' => fn ($q) => $q->orderByDesc('is_winner')->orderBy('rank')->orderByDesc('score'), 'entries.membership.user'])->findOrFail($id);

        return view('panel.loyalty.contest', ['contest' => $contest]);
    }

    public function resolveContest(Request $request, int $id, ContestService $contests)
    {
        $this->requireAdmin();
        $winners = $contests->resolve($this->ctx($request, $this->company()->onlineLocation()), Contest::forCompany($this->company())->findOrFail($id));

        return back()->with('ok', 'Konkurs rozstrzygnięty. Zwycięzców: '.count($winners).'.');
    }

    public function cards()
    {
        $this->requireAdmin();

        return view('panel.loyalty.cards', ['cards' => LoyaltyCard::forCompany($this->company())->with('membership.user')->latest()->paginate(50)]);
    }

    public function generateCards(Request $request)
    {
        $this->requireAdmin();
        $n = (int) $request->validate(['quantity' => ['required', 'integer', 'min:1', 'max:5000']])['quantity'];
        $prefix = strtoupper(substr($this->company()->slug, 0, 3));
        for ($i = 0; $i < $n; $i++) {
            do {
                $number = $prefix.Codes::numeric(9);
            } while (LoyaltyCard::where('company_id', $this->company()->id)->where('number', $number)->exists());
            LoyaltyCard::create(['company_id' => $this->company()->id, 'number' => $number]);
        }

        return back()->with('ok', "Wygenerowano {$n} numerów kart do druku.");
    }

    public function exportCards()
    {
        $cards = LoyaltyCard::forCompany($this->company())->where('status', 'UNASSIGNED')->orderBy('id')->get();

        return response()->streamDownload(function () use ($cards) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['number', 'qr_payload'], ';');
            foreach ($cards as $c) {
                fputcsv($out, [$c->number, $c->number], ';');
            }
            fclose($out);
        }, 'karty.csv', ['Content-Type' => 'text/csv']);
    }

    public function blockCard(Request $request, int $id)
    {
        $card = LoyaltyCard::forCompany($this->company())->findOrFail($id);
        $card->update(['status' => $card->status === 'BLOCKED' ? ($card->company_membership_id ? 'ACTIVE' : 'UNASSIGNED') : 'BLOCKED']);
        Audit::log($this->ctx($request), 'card.toggled', $card);

        return back()->with('ok', 'Zmieniono status karty.');
    }
}
