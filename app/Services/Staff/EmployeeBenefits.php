<?php

namespace App\Services\Staff;

use App\Exceptions\DomainException;
use App\Models\Company;
use App\Models\EmployeeAttendance;
use App\Models\EmployeeBenefit;
use App\Models\EmployeeGroup;
use App\Models\Location;
use App\Models\LocationStaff;
use App\Models\StaffMember;
use App\Services\Audit;
use App\Services\OperationContext;
use App\Services\Vouchers\ReceiptValidator;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Employee cards (module "staff").
 *  - At work today (attendance row from the schedule, a scanner PIN login or a manager check-in): the staff meal
 *    covers the bill up to the group's allowance (meals_per_day per day), the rest gets the on-duty discount.
 *  - Off duty: the off-duty discount. Discounts count towards the group's monthly limit; meals do not.
 *  - Nobody serves their own card (another employee or a manager PIN is needed).
 */
final class EmployeeBenefits
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function looksLikeCard(string $value): bool
    {
        $v = strtoupper(trim($value));

        return str_starts_with($v, 'OVYLY:E:') || (bool) preg_match('/^P-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $v);
    }

    public static function normalize(string $value): string
    {
        $v = strtoupper(trim($value));

        return str_starts_with($v, 'OVYLY:E:') ? substr($v, 8) : $v;
    }

    // --- cards ----------------------------------------------------------------------------------------------------

    public function issueCard(OperationContext $ctx, StaffMember $employee): StaffMember
    {
        if (! $employee->employee_group_id) {
            throw DomainException::make('employee.no_group', 'Najpierw przypisz pracownika do grupy świadczeń.');
        }
        $reissue = $employee->hasCard();
        do {
            $code = 'P-'.$this->random(4).'-'.$this->random(4);
        } while (StaffMember::forCompany($ctx->company)->where('card_code', $code)->exists());
        $employee->forceFill(['card_code' => $code, 'card_token' => Str::random(40), 'card_issued_at' => now()])->save();
        Audit::log($ctx, $reissue ? 'employee.card_reissued' : 'employee.card_issued', $employee);

        return $employee;
    }

    public function revokeCard(OperationContext $ctx, StaffMember $employee): void
    {
        $employee->forceFill(['card_code' => null, 'card_token' => null, 'card_issued_at' => null])->save();
        Audit::log($ctx, 'employee.card_revoked', $employee);
    }

    public function findByCard(Company $company, string $value): StaffMember
    {
        $employee = StaffMember::forCompany($company)->where('card_code', self::normalize($value))->with('group.locations')->first();
        if (! $employee) {
            throw DomainException::make('employee.card_not_found', 'Nie znaleziono karty pracowniczej.', 404);
        }

        return $employee;
    }

    // --- attendance -----------------------------------------------------------------------------------------------

    public function dutyToday(StaffMember $employee, ?Carbon $day = null): ?EmployeeAttendance
    {
        return EmployeeAttendance::forCompany($employee->company_id)->where('staff_member_id', $employee->id)
            ->whereDate('work_date', ($day ?? today())->toDateString())
            ->orderByRaw("FIELD(source, 'MANAGER', 'PIN', 'SCHEDULE')")->first();
    }

    /** A waiter logging in to the scanner is at work that day. */
    public function recordPinLogin(LocationStaff $role): void
    {
        $this->mark($role->staffMember, $role->location_id, 'PIN');
    }

    /** Manager confirms on the scanner that the employee works today (e.g. kitchen staff without a scanner PIN). */
    public function checkIn(OperationContext $ctx, StaffMember $employee): EmployeeAttendance
    {
        if (! $ctx->isManager()) {
            throw DomainException::make('auth.manager_required', 'Potwierdzenie obecności wymaga PIN-u managera.', 403);
        }
        $a = $this->mark($employee, $ctx->location?->id, 'MANAGER', ['authorized_by_staff_id' => ($ctx->authorizedBy ?? $ctx->staffRole)?->staff_member_id]);
        Audit::log($ctx, 'employee.checked_in', $employee);

        return $a;
    }

    /**
     * Saves the panel schedule for the given days: $days[staffId] = list of Y-m-d dates that are working days.
     * Only SCHEDULE rows of these employees within [$from, $to] are replaced; PIN and manager check-ins stay.
     *
     * @param  array<int, list<string>>  $days
     * @param  list<int>  $employeeIds
     */
    public function saveSchedule(OperationContext $ctx, array $employeeIds, Carbon $from, Carbon $to, array $days): int
    {
        $employees = StaffMember::forCompany($ctx->company)->whereIn('id', $employeeIds)->get()->keyBy('id');
        $count = 0;
        DB::transaction(function () use ($ctx, $employees, $from, $to, $days, &$count) {
            EmployeeAttendance::forCompany($ctx->company)->whereIn('staff_member_id', $employees->keys())->where('source', 'SCHEDULE')
                ->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])->delete();
            foreach ($days as $id => $dates) {
                $employee = $employees[(int) $id] ?? null;
                if (! $employee) {
                    continue;
                }
                foreach (array_unique((array) $dates) as $date) {
                    $d = Carbon::parse($date);
                    if ($d->lt($from) || $d->gt($to)) {
                        continue;
                    }
                    $this->mark($employee, null, 'SCHEDULE', ['panel_user_id' => $ctx->panelUser?->id], $d);
                    $count++;
                }
            }
        });
        Audit::log($ctx, 'employee.schedule_saved', null, null, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'days' => $count]);

        return $count;
    }

    private function mark(StaffMember $employee, ?int $locationId, string $source, array $extra = [], ?Carbon $day = null): EmployeeAttendance
    {
        return EmployeeAttendance::firstOrCreate(
            ['staff_member_id' => $employee->id, 'work_date' => ($day ?? today())->toDateString(), 'source' => $source],
            ['company_id' => $employee->company_id, 'location_id' => $locationId] + $extra,
        );
    }

    // --- benefits -------------------------------------------------------------------------------------------------

    /**
     * Everything the waiter needs before applying the card.
     *
     * @return array{employee: StaffMember, group: ?EmployeeGroup, duty: ?EmployeeAttendance, meals_left: int, discount_used: int, discount_left: ?int, problems: list<string>}
     */
    public function status(StaffMember $employee, Location $location): array
    {
        $group = $employee->group;
        $problems = [];
        if (! $employee->active) {
            $problems[] = 'Pracownik jest zablokowany.';
        }
        if (! $group || ! $group->active) {
            $problems[] = 'Pracownik nie ma aktywnej grupy świadczeń.';
        } elseif (! $group->isAvailableAt($location)) {
            $problems[] = 'Karta nie obowiązuje w tym lokalu ('.$group->locationLabel().').';
        }
        $duty = $this->dutyToday($employee);
        $mealsToday = $this->netCount($employee, 'MEAL', today()->startOfDay(), now()->endOfDay());
        $used = $this->discountUsed($employee);
        $limit = $group?->monthly_discount_limit !== null ? (int) $group->monthly_discount_limit : null;

        return [
            'employee' => $employee, 'group' => $group, 'duty' => $duty,
            'meals_left' => $group && $group->hasMeals() ? max(0, (int) $group->meals_per_day - $mealsToday) : 0,
            'discount_used' => $used, 'discount_left' => $limit === null ? null : max(0, $limit - $used),
            'problems' => $problems,
        ];
    }

    /**
     * Pure split of one bill.
     *
     * @return array{type: string, meal_amount: int, discount_amount: int, discount_percent: int, payable: int}
     */
    public static function split(EmployeeGroup $group, bool $onDuty, int $mealsLeft, ?int $discountLeft, int $bill): array
    {
        $meal = $onDuty && $group->hasMeals() && $mealsLeft > 0 ? min($bill, (int) $group->meal_allowance) : 0;
        $percent = (int) ($onDuty ? $group->on_duty_discount_percent : $group->off_duty_discount_percent);
        $discount = (int) round(($bill - $meal) * $percent / 100);
        if ($discountLeft !== null) {
            $discount = min($discount, $discountLeft);
        }

        return ['type' => $meal > 0 ? 'MEAL' : 'DISCOUNT', 'meal_amount' => $meal, 'discount_amount' => $discount,
            'discount_percent' => $percent, 'payable' => $bill - $meal - $discount];
    }

    /** @return array{color: string, title: string, text: string} */
    public static function banner(Company $company, array $split): array
    {
        $payName = (string) $company->setting('employee_meal_payment_name', 'Posiłek pracowniczy');
        $discount = $split['discount_amount'] > 0 ? ' Na pozostałą część udziel rabatu pracowniczego '.Money::format($split['discount_amount']).' ('.$split['discount_percent'].'%).' : '';
        if ($split['meal_amount'] > 0) {
            return ['color' => 'blue', 'title' => 'POSIŁEK PRACOWNICZY: '.Money::format($split['meal_amount']),
                'text' => 'Nabij cały rachunek w POS. Kwotę posiłku zamknij formą płatności „'.$payName.'”.'.$discount.' Pracownik dopłaca '.Money::format($split['payable']).'.'];
        }

        return ['color' => 'green', 'title' => 'RABAT PRACOWNICZY '.$split['discount_percent'].'%: '.Money::format($split['discount_amount']),
            'text' => 'Nabij cały rachunek w POS i udziel rabatu na rachunku. Pracownik płaci '.Money::format($split['payable']).'.'];
    }

    /** Applies the card to one bill: data {code, bill_total, pos_receipt_number, idempotency_key}. */
    public function apply(OperationContext $ctx, array $data): EmployeeBenefit
    {
        $location = $ctx->location ?? throw DomainException::make('location.required', 'Brak kontekstu lokalu.');
        $key = (string) ($data['idempotency_key'] ?? '');
        if ($key === '') {
            throw DomainException::make('idempotency.required', 'Brak klucza operacji.');
        }
        if ($existing = EmployeeBenefit::forCompany($ctx->company)->where('idempotency_key', $key)->first()) {
            return $existing->setAttribute('replayed', true);
        }
        $bill = (int) ($data['bill_total'] ?? 0);
        if ($bill <= 0) {
            throw DomainException::make('bill.required', 'Podaj kwotę rachunku.');
        }
        $receipt = ReceiptValidator::assertValid($location, $data['pos_receipt_number'] ?? null);
        $employee = $this->findByCard($ctx->company, (string) ($data['code'] ?? ''));
        $this->assertNotSelfService($ctx, $employee);

        $benefit = DB::transaction(function () use ($ctx, $location, $employee, $bill, $receipt, $key) {
            // Serialises benefits of one employee: daily meals and the monthly limit cannot be used twice in parallel.
            $employee = StaffMember::whereKey($employee->id)->lockForUpdate()->first()->load('group.locations');
            $s = $this->status($employee, $location);
            if ($s['problems']) {
                throw DomainException::make('employee.not_eligible', implode(' ', $s['problems']), 422);
            }
            $split = self::split($s['group'], $s['duty'] !== null, $s['meals_left'], $s['discount_left'], $bill);
            if ($split['meal_amount'] === 0 && $split['discount_amount'] === 0) {
                throw DomainException::make('employee.no_benefit', $s['discount_left'] === 0
                    ? 'Miesięczny limit rabatów pracownika jest wykorzystany.'
                    : 'Pracownikowi nie przysługuje teraz żadne świadczenie (posiłek wykorzystany lub brak rabatu w tej sytuacji).');
            }

            return EmployeeBenefit::create($split + [
                'company_id' => $ctx->company->id, 'staff_member_id' => $employee->id, 'employee_group_id' => $s['group']->id,
                'location_id' => $location->id, 'device_id' => $ctx->device?->id, 'served_by_staff_id' => $ctx->staff?->id,
                'panel_user_id' => $ctx->panelUser?->id, 'shift_id' => $ctx->shift?->id,
                'on_duty' => $s['duty'] !== null, 'duty_source' => $s['duty']?->source,
                'bill_total' => $bill, 'pos_receipt_number' => $receipt, 'idempotency_key' => $key,
            ]);
        });
        Audit::log($ctx, 'employee.benefit_applied', $benefit, null, ['employee' => $employee->name, 'type' => $benefit->type,
            'meal' => $benefit->meal_amount, 'discount' => $benefit->discount_amount, 'receipt' => $benefit->pos_receipt_number]);

        return $benefit;
    }

    public function void(OperationContext $ctx, int $id, string $reason, string $key): EmployeeBenefit
    {
        $original = EmployeeBenefit::forCompany($ctx->company)->whereKey($id)->where('type', '!=', 'VOID')->firstOrFail();
        if ($existing = EmployeeBenefit::forCompany($ctx->company)->where('idempotency_key', $key)->first()) {
            return $existing->setAttribute('replayed', true);
        }
        if ($ctx->location && ! $ctx->panelUser && $original->location_id !== $ctx->location->id) {
            throw DomainException::make('void.other_location', 'Storno możliwe tylko w lokalu, w którym naliczono świadczenie.', 403);
        }
        if (trim($reason) === '') {
            throw DomainException::make('void.reason_required', 'Podaj powód storna.');
        }
        $window = (int) config('ovyly.vouchers.waiter_void_minutes', 15);
        if (! $ctx->isManager() && ! $ctx->panelUser && $original->created_at->lt(now()->subMinutes($window))) {
            throw DomainException::make('auth.manager_required', "Minęło {$window} minut — storno wymaga PIN-u managera.", 403);
        }

        $void = DB::transaction(function () use ($ctx, $original, $reason, $key) {
            StaffMember::whereKey($original->staff_member_id)->lockForUpdate()->first();
            if ($original->voided()) {
                throw DomainException::make('void.already', 'To świadczenie zostało już anulowane.');
            }

            return EmployeeBenefit::create([
                'company_id' => $ctx->company->id, 'staff_member_id' => $original->staff_member_id, 'employee_group_id' => $original->employee_group_id,
                'location_id' => $original->location_id, 'device_id' => $ctx->device?->id, 'served_by_staff_id' => $ctx->staff?->id,
                'panel_user_id' => $ctx->panelUser?->id, 'shift_id' => $ctx->shift?->id, 'type' => 'VOID',
                'on_duty' => $original->on_duty, 'duty_source' => $original->duty_source, 'bill_total' => -$original->bill_total,
                'meal_amount' => -$original->meal_amount, 'discount_amount' => -$original->discount_amount,
                'discount_percent' => $original->discount_percent, 'payable' => -$original->payable,
                'pos_receipt_number' => $original->pos_receipt_number, 'related_benefit_id' => $original->id,
                'note' => mb_substr($reason, 0, 250), 'idempotency_key' => $key,
            ]);
        });
        Audit::log($ctx, 'employee.benefit_voided', $void, $reason, ['original_id' => $original->id]);

        return $void;
    }

    /** What the employee sees on their phone (no location context: the waiter's scanner checks the location). */
    public function cardSummary(StaffMember $employee): array
    {
        $group = $employee->group;
        $duty = $this->dutyToday($employee);
        $mealsToday = $this->netCount($employee, 'MEAL', today()->startOfDay(), now()->endOfDay());
        $used = $this->discountUsed($employee);
        $limit = $group?->monthly_discount_limit !== null ? (int) $group->monthly_discount_limit : null;

        return [
            'name' => $employee->name, 'card_code' => $employee->card_code, 'qr' => $employee->cardQrPayload(),
            'group' => $group?->name, 'rules' => $group?->summary(), 'locations' => $group?->locationLabel(),
            'on_duty' => $duty !== null, 'duty_source' => $duty?->source,
            'meals_per_day' => $group && $group->hasMeals() ? (int) $group->meals_per_day : 0,
            'meals_left_today' => $group && $group->hasMeals() ? max(0, (int) $group->meals_per_day - $mealsToday) : 0,
            'meal_allowance' => (int) ($group?->meal_allowance ?? 0),
            'on_duty_discount_percent' => (int) ($group?->on_duty_discount_percent ?? 0),
            'off_duty_discount_percent' => (int) ($group?->off_duty_discount_percent ?? 0),
            'discount_used_month' => $used, 'discount_limit_month' => $limit,
            'discount_left_month' => $limit === null ? null : max(0, $limit - $used),
        ];
    }

    /** Discounts granted this month (net of voids). */
    public function discountUsed(StaffMember $employee, ?Carbon $month = null): int
    {
        $m = $month ?? now();

        return (int) EmployeeBenefit::where('staff_member_id', $employee->id)
            ->whereBetween('created_at', [$m->copy()->startOfMonth(), $m->copy()->endOfMonth()])->sum('discount_amount');
    }

    /** Count of rows of a type minus their voids in the period. */
    private function netCount(StaffMember $employee, string $type, Carbon $from, Carbon $to): int
    {
        $ids = EmployeeBenefit::where('staff_member_id', $employee->id)->where('type', $type)->whereBetween('created_at', [$from, $to])->pluck('id');

        return $ids->count() - EmployeeBenefit::whereIn('related_benefit_id', $ids)->where('type', 'VOID')->count();
    }

    private function assertNotSelfService(OperationContext $ctx, StaffMember $employee): void
    {
        if ($ctx->staff?->id !== $employee->id) {
            return;
        }
        $approver = $ctx->authorizedBy?->staff_member_id;
        if ($approver === null || $approver === $employee->id) {
            throw DomainException::make('employee.self_service', 'Nie możesz naliczyć świadczenia na własną kartę. Poproś innego pracownika albo managera o PIN.', 403);
        }
    }

    private function random(int $length): string
    {
        $s = '';
        for ($i = 0; $i < $length; $i++) {
            $s .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $s;
    }
}
