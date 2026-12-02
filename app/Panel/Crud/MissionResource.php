<?php

namespace App\Panel\Crud;

use App\Models\Company;
use App\Models\Mission;
use App\Models\Reward;
use Illuminate\Database\Eloquent\Model;

class MissionResource extends CrudResource
{
    public function model(): string
    {
        return Mission::class;
    }

    public function title(): string
    {
        return 'Misje';
    }

    public function singular(): string
    {
        return 'misję';
    }

    public function feature(): ?string
    {
        return 'rewards.missions';
    }

    public function description(): ?string
    {
        return 'Wyzwania z automatyczną nagrodą. Zgodnie z zasadami Google misje nie mogą dotyczyć wystawiania opinii.';
    }

    public function fields(Company $company): array
    {
        return [
            'name' => ['label' => 'Nazwa', 'rules' => ['required', 'string', 'max:120']],
            'description' => ['label' => 'Opis dla gościa', 'type' => 'textarea'],
            'kind' => ['label' => 'Rodzaj', 'type' => 'select', 'options' => Mission::KINDS, 'rules' => ['required']],
            'target' => ['label' => 'Cel (liczba wizyt / lokali / realizacji, lub kwota w groszach dla „Wydaj kwotę”)', 'type' => 'number', 'rules' => ['required', 'integer', 'min:1']],
            'period' => ['label' => 'Okres', 'type' => 'select', 'options' => ['MONTH' => 'Co miesiąc', 'ALL_TIME' => 'Bez limitu czasu', 'CAMPAIGN' => 'W ramach kampanii (daty)'], 'rules' => ['required']],
            'starts_at' => ['label' => 'Start', 'type' => 'datetime'],
            'ends_at' => ['label' => 'Koniec', 'type' => 'datetime'],
            'reward_points' => ['label' => 'Bonus punktowy', 'type' => 'number', 'default' => 0, 'rules' => ['nullable', 'integer', 'min:0']],
            'reward_id' => ['label' => 'Nagroda', 'type' => 'select', 'options' => Reward::forCompany($company)->pluck('name', 'id')->all()],
            'repeatable' => ['label' => 'Można powtarzać', 'type' => 'checkbox'],
            'active' => ['label' => 'Aktywna', 'type' => 'checkbox', 'default' => true],
        ];
    }

    public function columns(): array
    {
        return [
            'name' => ['Nazwa', fn ($m) => $m->name],
            'kind' => ['Rodzaj', fn ($m) => Mission::KINDS[$m->kind] ?? $m->kind],
            'target' => ['Cel', fn ($m) => $m->target],
            'prize' => ['Nagroda', fn ($m) => trim(($m->reward_points ? '+'.$m->reward_points.' pkt ' : '').($m->reward?->name ?? ''))],
            'active' => ['Aktywna', fn ($m) => $m->active ? 'tak' : 'nie'],
        ];
    }

    public function validateExtra(array $data, Company $company, ?Model $model): ?string
    {
        return empty($data['reward_points']) && empty($data['reward_id']) ? 'Ustaw bonus punktowy lub nagrodę.' : null;
    }
}
