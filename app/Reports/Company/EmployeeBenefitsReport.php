<?php

namespace App\Reports\Company;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

/** Staff meals and employee discounts per employee (net of voids) - basis for payroll / benefit accounting. */
class EmployeeBenefitsReport extends Report
{
    public static function audience(): string
    {
        return 'admin';
    }

    public static function key(): string
    {
        return 'employee-benefits';
    }

    public static function title(): string
    {
        return 'Świadczenia pracownicze';
    }

    public static function category(): string
    {
        return 'Kadry';
    }

    public static function description(): string
    {
        return 'Posiłki i rabaty pracownicze per pracownik (po stornach) — podstawa do rozliczeń płacowych.';
    }

    public static function feature(): ?string
    {
        return 'staff';
    }

    public function build(ReportContext $ctx): ReportResult
    {
        $base = fn () => $ctx->scope(DB::table('employee_benefits as b'), 'b.company_id', 'b.location_id')->whereBetween('b.created_at', [$ctx->from, $ctx->to]);
        $people = $base()->join('staff_members as s', 's.id', '=', 'b.staff_member_id')->leftJoin('employee_groups as g', 'g.id', '=', 'b.employee_group_id')
            ->groupBy('s.id', 's.name')
            ->selectRaw("s.name as employee, MAX(g.name) as grp,
                SUM(CASE WHEN b.type='MEAL' THEN 1 WHEN b.type='VOID' AND b.meal_amount<0 THEN -1 ELSE 0 END) as meals,
                SUM(b.meal_amount) as meal_value, SUM(b.discount_amount) as discount_value, SUM(b.bill_total) as bills, SUM(b.payable) as paid")
            ->orderBy('s.name')->get()->map(fn ($r) => (array) $r)->all();
        $rows = $base()->join('staff_members as s', 's.id', '=', 'b.staff_member_id')->leftJoin('locations as l', 'l.id', '=', 'b.location_id')
            ->leftJoin('staff_members as w', 'w.id', '=', 'b.served_by_staff_id')->orderBy('b.created_at')
            ->selectRaw("b.created_at, l.name as location, s.name as employee, CASE b.type WHEN 'MEAL' THEN 'Posiłek' WHEN 'DISCOUNT' THEN 'Rabat' ELSE 'Storno' END as kind,
                CASE WHEN b.on_duty=1 THEN 'w pracy' ELSE 'poza pracą' END as duty, b.bill_total, b.meal_amount, b.discount_amount, b.payable, b.pos_receipt_number as receipt, w.name as staff")
            ->get()->map(fn ($r) => (array) $r)->all();

        return (new ReportResult)
            ->summary('Posiłki pracownicze', array_sum(array_column($people, 'meals')), 'int')
            ->summary('Wartość posiłków', (int) array_sum(array_column($people, 'meal_value')), 'money')
            ->summary('Wartość rabatów', (int) array_sum(array_column($people, 'discount_value')), 'money')
            ->section('Per pracownik', ['employee' => ['Pracownik', 'text'], 'grp' => ['Grupa', 'text'], 'meals' => ['Posiłki', 'int'], 'meal_value' => ['Wartość posiłków', 'money'],
                'discount_value' => ['Rabaty', 'money'], 'bills' => ['Rachunki', 'money'], 'paid' => ['Zapłacił', 'money']],
                $people, ReportResult::totals($people, ['meals', 'meal_value', 'discount_value', 'bills', 'paid'], ['employee' => 'Razem']))
            ->section('Rejestr', ['created_at' => ['Czas', 'datetime'], 'location' => ['Lokal', 'text'], 'employee' => ['Pracownik', 'text'], 'kind' => ['Rodzaj', 'text'],
                'duty' => ['Status', 'text'], 'bill_total' => ['Rachunek', 'money'], 'meal_amount' => ['Posiłek', 'money'], 'discount_amount' => ['Rabat', 'money'],
                'payable' => ['Zapłacił', 'money'], 'receipt' => ['Nr rachunku POS', 'text'], 'staff' => ['Obsłużył(a)', 'text']], $rows)
            ->note('Kwoty po uwzględnieniu storn. Sposób rozliczenia posiłków i rabatów (przychód pracownika, ZFŚS, koszt) ustal z księgowością.');
    }
}
