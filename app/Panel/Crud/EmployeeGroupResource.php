<?php

namespace App\Panel\Crud;

use App\Models\Company;
use App\Models\EmployeeGroup;
use App\Models\Location;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

class EmployeeGroupResource extends CrudResource
{
    public function model(): string
    {
        return EmployeeGroup::class;
    }

    public function title(): string
    {
        return 'Grupy świadczeń pracowniczych';
    }

    public function singular(): string
    {
        return 'grupę';
    }

    public function feature(): ?string
    {
        return 'staff';
    }

    public function description(): ?string
    {
        return 'Zasady kart pracowniczych. W dniu pracy (grafik, logowanie PIN-em do skanera albo potwierdzenie managera) posiłek pracowniczy pokrywa rachunek do ustalonej kwoty, a reszta dostaje rabat „w pracy”. Poza pracą obowiązuje rabat „poza pracą”. Miesięczny limit dotyczy tylko rabatów, nie posiłków.';
    }

    public function fields(Company $company): array
    {
        return [
            'name' => ['label' => 'Nazwa grupy', 'rules' => ['required', 'string', 'max:120'], 'hint' => 'np. Sala, Kuchnia, Biuro'],
            'meal_allowance' => ['label' => 'Posiłek pracowniczy w dniu pracy — do kwoty (zł, puste = brak posiłków)', 'type' => 'money'],
            'meals_per_day' => ['label' => 'Liczba posiłków dziennie', 'type' => 'number', 'default' => 1, 'rules' => ['required', 'integer', 'min:0', 'max:5']],
            'on_duty_discount_percent' => ['label' => 'Rabat w dniu pracy (%)', 'type' => 'number', 'default' => 0, 'rules' => ['required', 'integer', 'min:0', 'max:100'], 'hint' => 'na część rachunku ponad posiłek'],
            'off_duty_discount_percent' => ['label' => 'Rabat poza pracą (%)', 'type' => 'number', 'default' => 0, 'rules' => ['required', 'integer', 'min:0', 'max:100']],
            'monthly_discount_limit' => ['label' => 'Miesięczny limit rabatów (zł, puste = bez limitu)', 'type' => 'money'],
            'location_scope' => ['label' => 'Gdzie działa karta', 'type' => 'select', 'options' => ['ALL_LOCATIONS' => 'Wszystkie lokale', 'SELECTED_LOCATIONS' => 'Wybrane lokale'], 'rules' => ['required'], 'default' => 'ALL_LOCATIONS'],
            'location_ids' => ['label' => 'Wybrane lokale', 'type' => 'multiselect', 'relation' => 'locations', 'options' => Location::forCompany($company)->where('is_virtual', false)->pluck('name', 'id')->all()],
            'active' => ['label' => 'Aktywna', 'type' => 'checkbox', 'default' => true],
        ];
    }

    public function fill(Model $model, array $data, Company $company): void
    {
        parent::fill($model, $data, $company);
        $model->meal_allowance ??= 0;
    }

    public function columns(): array
    {
        return [
            'name' => ['Grupa', fn ($m) => $m->name],
            'meal' => ['Posiłek w pracy', fn ($m) => $m->hasMeals() ? 'do '.Money::format((int) $m->meal_allowance).' × '.$m->meals_per_day : '—'],
            'on' => ['Rabat w pracy', fn ($m) => $m->on_duty_discount_percent.'%'],
            'off' => ['Rabat poza pracą', fn ($m) => $m->off_duty_discount_percent.'%'],
            'limit' => ['Limit / mies.', fn ($m) => $m->monthly_discount_limit ? Money::format((int) $m->monthly_discount_limit) : 'bez limitu'],
            'scope' => ['Lokale', fn ($m) => $m->locationLabel()],
            'people' => ['Pracownicy', fn ($m) => $m->employees()->count()],
            'active' => ['Aktywna', fn ($m) => $m->active ? 'tak' : 'nie'],
        ];
    }
}
