<?php

namespace App\Panel\Crud;

use App\Models\BookingResource;
use App\Models\Company;
use App\Models\Location;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

class BookingResourceResource extends CrudResource
{
    public function model(): string
    {
        return BookingResource::class;
    }

    public function title(): string
    {
        return 'Stoliki, pokoje i stanowiska';
    }

    public function singular(): string
    {
        return 'zasób rezerwacji';
    }

    public function feature(): ?string
    {
        return 'bookings';
    }

    public function fields(Company $company): array
    {
        return [
            'location_id' => ['label' => 'Lokal', 'type' => 'select', 'options' => Location::forCompany($company)->where('is_virtual', false)->pluck('name', 'id')->all(), 'rules' => ['required', 'integer']],
            'name' => ['label' => 'Nazwa', 'rules' => ['required', 'string', 'max:80']],
            'kind' => ['label' => 'Rodzaj', 'type' => 'select', 'options' => ['TABLE' => 'Stolik', 'ROOM' => 'Pokój', 'STATION' => 'Stanowisko', 'SERVICE' => 'Usługa', 'CLASS' => 'Zajęcia'], 'rules' => ['required']],
            'capacity' => ['label' => 'Pojemność (osoby)', 'type' => 'number', 'default' => 2, 'rules' => ['required', 'integer', 'min:1']],
            'slot_minutes' => ['label' => 'Długość slotu (min)', 'type' => 'number', 'default' => 120, 'rules' => ['required', 'integer', 'min:15']],
            'open_from' => ['label' => 'Otwarte od (GG:MM)', 'default' => '12:00', 'rules' => ['required', 'date_format:H:i']],
            'open_to' => ['label' => 'Otwarte do (GG:MM)', 'default' => '22:00', 'rules' => ['required', 'date_format:H:i']],
            'price' => ['label' => 'Cena (zł, opcjonalnie)', 'type' => 'money'],
            'active' => ['label' => 'Aktywny', 'type' => 'checkbox', 'default' => true],
        ];
    }

    public function fill(Model $model, array $data, Company $company): void
    {
        $from = $data['open_from'];
        $to = $data['open_to'];
        unset($data['open_from'], $data['open_to']);
        $fields = $this->fields($company);
        unset($fields['open_from'], $fields['open_to']);
        foreach ($fields as $name => $f) {
            $v = $data[$name] ?? null;
            $model->{$name} = match ($f['type'] ?? 'text') {
                'money' => $v ? Money::parse($v) : null,
                'checkbox' => (bool) $v,
                default => $v,
            };
        }
        $model->company_id = $company->id;
        $model->opening_hours = collect(range(1, 7))->mapWithKeys(fn ($d) => [(string) $d => [$from, $to]])->all();
        if (! Location::forCompany($company)->whereKey($model->location_id)->exists()) {
            abort(404);
        }
    }

    public function formValue(?Model $model, string $name, array $f): mixed
    {
        if ($model && in_array($name, ['open_from', 'open_to'], true)) {
            return $model->opening_hours['1'][$name === 'open_from' ? 0 : 1] ?? $f['default'];
        }

        return parent::formValue($model, $name, $f);
    }

    public function columns(): array
    {
        return [
            'location' => ['Lokal', fn ($m) => $m->location?->name],
            'name' => ['Nazwa', fn ($m) => $m->name],
            'kind' => ['Rodzaj', fn ($m) => $m->kind],
            'capacity' => ['Osoby', fn ($m) => $m->capacity],
            'hours' => ['Godziny', fn ($m) => implode('–', $m->opening_hours['1'] ?? [])],
        ];
    }
}
