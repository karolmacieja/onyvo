<?php

namespace App\Panel\Crud;

use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\Location;
use Illuminate\Database\Eloquent\Model;

class LocationResource extends CrudResource
{
    public function model(): string
    {
        return Location::class;
    }

    public function title(): string
    {
        return 'Lokale';
    }

    public function singular(): string
    {
        return 'lokal';
    }

    public function description(): ?string
    {
        return 'Lokale fizyczne oraz wirtualny „Sklep Online / Centrala” (sprzedaż WWW, kampanie centralne i konkursy).';
    }

    public function fields(Company $company): array
    {
        return [
            'name' => ['label' => 'Nazwa', 'rules' => ['required', 'string', 'max:120']],
            'code' => ['label' => 'Kod lokalu (np. LOK-01)', 'rules' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-]+$/']],
            'legal_entity_id' => ['label' => 'Spółka', 'type' => 'select', 'options' => LegalEntity::forCompany($company)->pluck('name', 'id')->all(), 'rules' => ['required', 'integer']],
            'is_virtual' => ['label' => 'Lokal wirtualny (Sklep Online / Centrala)', 'type' => 'checkbox'],
            'address' => ['label' => 'Adres'],
            'city' => ['label' => 'Miasto'],
            'lat' => ['label' => 'Szerokość geogr. (Wallet: powiadomienia w pobliżu)', 'rules' => ['nullable', 'numeric', 'between:-90,90']],
            'lng' => ['label' => 'Długość geogr.', 'rules' => ['nullable', 'numeric', 'between:-180,180']],
            'google_place_id' => ['label' => 'Google Place ID', 'hint' => 'Do linku opinii i synchronizacji ocen.'],
            'google_review_url' => ['label' => 'Bezpośredni link do opinii (opcjonalnie, np. g.page/r/…/review)', 'rules' => ['nullable', 'url']],
            'manager_email' => ['label' => 'E-mail managera (wiadomości od gości)', 'rules' => ['nullable', 'email']],
            'receipt_regex' => ['label' => 'Format numeru rachunku POS (regex)', 'hint' => 'Puste = ustawienie sieci. Np. ^[0-9]{1,6}$'],
            'active' => ['label' => 'Aktywny', 'type' => 'checkbox', 'default' => true],
        ];
    }

    public function validateExtra(array $data, Company $company, ?Model $model): ?string
    {
        if (! LegalEntity::forCompany($company)->whereKey($data['legal_entity_id'] ?? 0)->exists()) {
            return 'Wybierz spółkę.';
        }
        $code = strtoupper($data['code'] ?? '');
        if (Location::forCompany($company)->where('code', $code)->when($model, fn ($q) => $q->whereKeyNot($model->id))->exists()) {
            return 'Kod lokalu musi być unikalny w sieci.';
        }
        if (! empty($data['receipt_regex']) && @preg_match('#'.$data['receipt_regex'].'#', '') === false) {
            return 'Nieprawidłowe wyrażenie regularne.';
        }

        return null;
    }

    public function fill(Model $model, array $data, Company $company): void
    {
        parent::fill($model, $data, $company);
        $model->code = strtoupper((string) $model->code);
    }

    public function columns(): array
    {
        return [
            'name' => ['Nazwa', fn ($m) => $m->name.($m->is_virtual ? ' (wirtualny)' : '')],
            'code' => ['Kod', fn ($m) => $m->code],
            'entity' => ['Spółka', fn ($m) => $m->legalEntity?->name],
            'google' => ['Opinie Google', fn ($m) => $m->googleReviewUrl() ? 'skonfigurowane' : '—'],
            'active' => ['Aktywny', fn ($m) => $m->active ? 'tak' : 'nie'],
        ];
    }
}
