<?php

namespace App\Http\Controllers\Panel;

use App\Models\EmployeeAttendance;
use App\Models\EmployeeBenefit;
use App\Models\EmployeeGroup;
use App\Models\StaffMember;
use App\Services\Audit;
use App\Services\Staff\EmployeeBenefits;
use App\Support\Hosts;
use App\Support\Qr;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Staff module: employee cards, benefit groups, work schedule and benefit history. */
class EmployeeController extends PanelController
{
    /** Managers see employees of their locations and those not assigned to any location (e.g. kitchen staff). */
    private function employees(): Builder
    {
        $q = StaffMember::forCompany($this->company());
        $scope = $this->user()->locationScope();
        if ($scope !== null) {
            $q->where(fn ($w) => $w->whereHas('locations', fn ($l) => $l->whereIn('locations.id', $scope))->orWhereDoesntHave('locations'));
        }

        return $q;
    }

    private function employee(int $id): StaffMember
    {
        return $this->employees()->findOrFail($id);
    }

    private function groups()
    {
        return EmployeeGroup::forCompany($this->company())->where('active', true)->orderBy('name')->get();
    }

    public function index(EmployeeBenefits $benefits)
    {
        $employees = $this->employees()->with('group')->orderByDesc('active')->orderBy('name')->get();
        $onDuty = EmployeeAttendance::forCompany($this->company())->whereDate('work_date', today())->pluck('source', 'staff_member_id');

        return view('panel.employees.index', ['employees' => $employees, 'groups' => $this->groups(), 'onDuty' => $onDuty,
            'hasGroups' => EmployeeGroup::forCompany($this->company())->exists()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['nullable', 'email'], 'phone' => ['nullable', 'string', 'max:20'],
            'employee_group_id' => ['nullable', Rule::exists('employee_groups', 'id')->where('company_id', $this->company()->id)]]);
        $s = StaffMember::create($data + ['company_id' => $this->company()->id]);
        Audit::log($this->ctx($request), 'staff.created', $s);

        return redirect('/pracownicy/'.$s->id)->with('ok', 'Dodano pracownika. Wydaj mu kartę pracowniczą.');
    }

    public function show(int $id, EmployeeBenefits $benefits)
    {
        $e = $this->employee($id)->load('group.locations');
        $link = $e->card_token ? Hosts::url(Hosts::tenant($this->company()->slug), '/karta-pracownicza/'.$e->card_token) : null;

        return view('panel.employees.show', [
            'e' => $e, 'groups' => $this->groups(), 'link' => $link,
            'qr' => $e->hasCard() ? Qr::svg($e->cardQrPayload()) : null,
            'linkQr' => $link ? Qr::svg($link) : null,
            'duty' => $benefits->dutyToday($e),
            'discountUsed' => $benefits->discountUsed($e),
            'benefits' => EmployeeBenefit::forCompany($this->company())->where('staff_member_id', $e->id)->with(['location', 'servedBy'])->orderByDesc('id')->limit(50)->get(),
            'attendance' => EmployeeAttendance::forCompany($this->company())->where('staff_member_id', $e->id)
                ->whereBetween('work_date', [today()->subDays(30)->toDateString(), today()->addDays(30)->toDateString()])->orderBy('work_date')->get(),
        ]);
    }

    public function assignGroup(Request $request, int $id)
    {
        $e = $this->employee($id);
        $data = $request->validate(['employee_group_id' => ['nullable', Rule::exists('employee_groups', 'id')->where('company_id', $this->company()->id)]]);
        $e->forceFill(['employee_group_id' => $data['employee_group_id'] ?? null])->save();
        Audit::log($this->ctx($request), 'employee.group_assigned', $e, null, ['group_id' => $e->employee_group_id]);

        return back()->with('ok', 'Zapisano grupę świadczeń.');
    }

    public function issueCard(Request $request, int $id, EmployeeBenefits $benefits)
    {
        $e = $this->employee($id);
        $had = $e->hasCard();
        $benefits->issueCard($this->ctx($request), $e);

        return redirect('/pracownicy/'.$e->id)->with('ok', $had ? 'Wydano nową kartę — poprzedni kod i link przestały działać.' : 'Wydano kartę pracowniczą.');
    }

    public function revokeCard(Request $request, int $id, EmployeeBenefits $benefits)
    {
        $benefits->revokeCard($this->ctx($request), $this->employee($id));

        return back()->with('ok', 'Karta unieważniona.');
    }

    public function schedule(Request $request)
    {
        $start = $this->weekStart($request->query('tydzien'));
        $days = collect(range(0, 6))->map(fn ($i) => $start->copy()->addDays($i));
        $employees = $this->employees()->where('active', true)->whereNotNull('employee_group_id')->orderBy('name')->get();
        $rows = EmployeeAttendance::forCompany($this->company())->whereIn('staff_member_id', $employees->pluck('id'))
            ->whereBetween('work_date', [$start->toDateString(), $start->copy()->addDays(6)->toDateString()])->get();
        $cells = [];
        foreach ($rows as $r) {
            $cells[$r->staff_member_id][$r->work_date->toDateString()][] = $r->source;
        }

        return view('panel.employees.schedule', ['start' => $start, 'days' => $days, 'employees' => $employees, 'cells' => $cells]);
    }

    public function saveSchedule(Request $request, EmployeeBenefits $benefits)
    {
        $data = $request->validate(['week' => ['required', 'date'], 'days' => ['nullable', 'array'], 'days.*' => ['array'], 'days.*.*' => ['date']]);
        $start = $this->weekStart($data['week']);
        $ids = $this->employees()->where('active', true)->whereNotNull('employee_group_id')->pluck('id')->all();
        $count = $benefits->saveSchedule($this->ctx($request), $ids, $start, $start->copy()->addDays(6), $data['days'] ?? []);

        return redirect('/pracownicy/grafik?tydzien='.$start->toDateString())->with('ok', "Zapisano grafik ({$count} dni pracy).");
    }

    public function voidBenefit(Request $request, int $id, EmployeeBenefits $benefits)
    {
        $b = EmployeeBenefit::forCompany($this->company())->findOrFail($id);
        abort_unless($b->location_id === null || $this->user()->canAccessLocation($b->location_id), 403);
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'max:250']])['reason'];
        $benefits->void($this->ctx($request), $id, $reason, 'void:'.$id);

        return back()->with('ok', 'Świadczenie anulowane.');
    }

    private function weekStart(?string $date): Carbon
    {
        try {
            $d = $date ? Carbon::parse($date) : today();
        } catch (\Throwable) {
            $d = today();
        }

        return $d->startOfWeek(Carbon::MONDAY)->startOfDay();
    }
}
