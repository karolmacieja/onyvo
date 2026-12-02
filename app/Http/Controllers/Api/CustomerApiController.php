<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\Contest;
use App\Models\Reward;
use App\Models\User;
use App\Models\UserReward;
use App\Models\Voucher;
use App\Services\Customers\CustomerDirectory;
use App\Services\Loyalty\ContestService;
use App\Services\Loyalty\DynamicToken;
use App\Services\Loyalty\MissionEngine;
use App\Services\Tenancy\Features;
use App\Services\Vouchers\VoucherOwnership;
use Illuminate\Http\Request;

/** Customer API (Sanctum token). Tenant-scoped endpoints need Host or X-Tenant-ID; /me/wallet spans companies. */
class CustomerApiController extends Controller
{
    private function user(Request $r): User
    {
        return $r->user('sanctum');
    }

    private function company(): Company
    {
        return app('tenant');
    }

    private function membership(Request $r): CompanyMembership
    {
        return app(CustomerDirectory::class)->ensureMembership($this->user($r), $this->company(), null, 'api');
    }

    public function me(Request $r)
    {
        $u = $this->user($r);

        return ['id' => $u->uuid, 'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone, 'universal_qr' => 'ORYVO:C:'.$u->card_token];
    }

    /**
     * Consolidated wallet for the shared ORYVO App: every company the customer has visited (and that is present in
     * the shared app), with balances and vouchers. Each company still only sees its own data.
     */
    public function wallet(Request $r)
    {
        $u = $this->user($r);

        return CompanyMembership::where('user_id', $u->id)->where('status', 'ACTIVE')->with('company')->get()
            ->filter(fn ($m) => $m->company->isOperational() && $m->company->in_oryvo_app)
            ->map(fn ($m) => [
                'company' => ['tenant_id' => $m->company->uuid, 'name' => $m->company->displayName(), 'color' => $m->company->brand('primary_color', '#14232B')],
                'points' => (int) $m->points_balance, 'stamps' => (int) $m->stamps_balance,
                'vouchers' => Voucher::where('company_id', $m->company_id)->where('owner_user_id', $u->id)->whereIn('status', ['ACTIVE', 'PARTIALLY_USED'])->get()
                    ->map(fn ($v) => $this->voucherDto($v)),
                'rewards' => UserReward::where('company_membership_id', $m->id)->where('status', 'AVAILABLE')->with('reward')->get()
                    ->map(fn ($ur) => ['id' => $ur->id, 'name' => $ur->reward->name, 'expires_at' => $ur->expires_at?->toIso8601String()]),
            ])->values();
    }

    public function card(Request $r)
    {
        $m = $this->membership($r);

        return ['points' => (int) $m->points_balance, 'stamps' => (int) $m->stamps_balance, 'visits' => (int) $m->visits_count,
            'static_qr' => 'ORYVO:C:'.$this->user($r)->card_token, 'consents' => ['email' => $m->consent_marketing_email, 'sms' => $m->consent_marketing_sms, 'push' => $m->consent_marketing_push]];
    }

    public function token(Request $r)
    {
        $target = (string) $r->query('target', 'P');
        abort_unless(preg_match('/^(P|[RU]\d+)$/', $target), 422);
        $m = $this->membership($r);

        return DynamicToken::issue($m->user_id, $m->company_id, $target);
    }

    public function rewards(Request $r)
    {
        abort_unless(Features::enabled($this->company(), 'rewards'), 404);
        $m = $this->membership($r);

        return [
            'catalog' => Reward::forCompany($this->company())->where('active', true)->with('locations')->get()->map(fn ($rw) => [
                'id' => $rw->id, 'name' => $rw->name, 'description' => $rw->description, 'cost_points' => $rw->cost_points, 'cost_stamps' => $rw->cost_stamps,
                'availability' => $rw->locationLabel(), 'affordable' => (! $rw->cost_points || $m->points_balance >= $rw->cost_points) && (! $rw->cost_stamps || $m->stamps_balance >= $rw->cost_stamps)]),
            'mine' => UserReward::where('company_membership_id', $m->id)->where('status', 'AVAILABLE')->with('reward.locations', 'onlyLocation')->get()->map(fn ($ur) => [
                'id' => $ur->id, 'name' => $ur->reward->name, 'availability' => $ur->onlyLocation ? 'Tylko w: '.$ur->onlyLocation->name : $ur->reward->locationLabel(),
                'expires_at' => $ur->expires_at?->toIso8601String()]),
        ];
    }

    public function vouchers(Request $r)
    {
        return Voucher::forCompany($this->company())->where('owner_user_id', $this->user($r)->id)->latest()->get()->map(fn ($v) => $this->voucherDto($v));
    }

    public function claim(Request $r, VoucherOwnership $ownership)
    {
        return $this->voucherDto($ownership->claim($this->company(), $this->user($r), (string) $r->validate(['code' => ['required', 'string']])['code']));
    }

    public function transfer(Request $r, int $id, VoucherOwnership $ownership)
    {
        $v = Voucher::forCompany($this->company())->findOrFail($id);

        return $this->voucherDto($ownership->transfer($this->company(), $this->user($r), $v, (string) $r->validate(['recipient' => ['required', 'string']])['recipient']));
    }

    public function missions(Request $r, MissionEngine $engine)
    {
        return collect($engine->overview($this->membership($r)))->map(fn ($x) => ['id' => $x['mission']->id, 'name' => $x['mission']->name,
            'description' => $x['mission']->description, 'target' => $x['mission']->target, 'progress' => $x['progress'], 'completed' => $x['completed']]);
    }

    public function contests(Request $r)
    {
        return Contest::forCompany($this->company())->where('status', 'ACTIVE')->get()->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'rules' => $c->rules,
            'entry_rule' => $c->entry_rule, 'ends_at' => $c->ends_at->toIso8601String()]);
    }

    public function joinContest(Request $r, int $id, ContestService $contests)
    {
        $e = $contests->join(Contest::forCompany($this->company())->findOrFail($id), $this->membership($r));

        return ['joined' => true, 'tickets' => $e->tickets];
    }

    public function consents(Request $r, CustomerDirectory $customers)
    {
        $data = $r->validate(['email' => ['nullable', 'boolean'], 'sms' => ['nullable', 'boolean'], 'push' => ['nullable', 'boolean']]);
        $m = $this->membership($r);
        $customers->setConsents($m, $data, 'api', $r->ip());

        return ['email' => $m->consent_marketing_email, 'sms' => $m->consent_marketing_sms, 'push' => $m->consent_marketing_push];
    }

    private function voucherDto(Voucher $v): array
    {
        return ['id' => $v->id, 'code' => $v->code, 'qr' => 'ORYVO:V:'.$v->code_normalized, 'status' => $v->status->value, 'type' => $v->type->value,
            'balance' => (int) $v->balance, 'initial_value' => (int) $v->initial_value, 'expires_at' => $v->expires_at?->toIso8601String(),
            'url' => \App\Support\Hosts::url(\App\Support\Hosts::tenant($v->company->slug), 'v/'.$v->public_token)];
    }
}
