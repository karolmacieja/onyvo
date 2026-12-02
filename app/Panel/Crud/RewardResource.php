<?php

namespace App\Panel\Crud;

use App\Models\Company;
use App\Models\Location;
use App\Models\Reward;

class RewardResource extends CrudResource
{
    public function model(): string
    {
        return Reward::class;
    }

    public function title(): string
    {
        return 'Katalog nagród';
    }

    public function singular(): string
    {
        return 'nagrodę';
    }

    public function feature(): ?string
    {
        return 'rewards';
    }

    public function description(): ?string
    {
        return 'Nagrody wymienne za punkty lub pieczątki. Dostępność: cała sieć lub wybrane lokale (czytelna etykieta w katalogu dla gościa).';
    }

    public function fields(Company $company): array
    {
        return [
            'name' => ['label' => 'Nazwa', 'rules' => ['required', 'string', 'max:120']],
            'description' => ['label' => 'Opis', 'type' => 'textarea'],
            'cost_points' => ['label' => 'Koszt w punktach', 'type' => 'number', 'rules' => ['nullable', 'integer', 'min:0']],
            'cost_stamps' => ['label' => 'Koszt w pieczątkach', 'type' => 'number', 'rules' => ['nullable', 'integer', 'min:0']],
            'location_scope' => ['label' => 'Dostępność', 'type' => 'select', 'options' => ['ALL_LOCATIONS' => 'Wszystkie lokale', 'SELECTED_LOCATIONS' => 'Wybrane lokale'], 'rules' => ['required'], 'default' => 'ALL_LOCATIONS'],
            'location_ids' => ['label' => 'Wybrane lokale', 'type' => 'multiselect', 'relation' => 'locations', 'options' => Location::forCompany($company)->where('is_virtual', false)->pluck('name', 'id')->all()],
            'stock' => ['label' => 'Limit sztuk (puste = bez limitu)', 'type' => 'number', 'rules' => ['nullable', 'integer', 'min:0']],
            'valid_days' => ['label' => 'Ważność po odebraniu (dni)', 'type' => 'number', 'default' => 30, 'rules' => ['required', 'integer', 'min:1']],
            'active' => ['label' => 'Aktywna', 'type' => 'checkbox', 'default' => true],
        ];
    }

    public function columns(): array
    {
        return [
            'name' => ['Nazwa', fn ($m) => $m->name],
            'cost' => ['Koszt', fn ($m) => trim(($m->cost_points ? $m->cost_points.' pkt ' : '').($m->cost_stamps ? $m->cost_stamps.' piecz.' : '')) ?: 'tylko ręcznie'],
            'scope' => ['Dostępność', fn ($m) => $m->locationLabel()],
            'stock' => ['Stan', fn ($m) => $m->stock ?? '∞'],
            'active' => ['Aktywna', fn ($m) => $m->active ? 'tak' : 'nie'],
        ];
    }
}
