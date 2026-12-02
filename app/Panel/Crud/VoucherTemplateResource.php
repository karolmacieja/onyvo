<?php

namespace App\Panel\Crud;

use App\Enums\TaxMode;
use App\Enums\VoucherType;
use App\Models\Company;
use App\Models\Location;
use App\Models\VoucherDesign;
use App\Models\VoucherTemplate;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

class VoucherTemplateResource extends CrudResource
{
    public function model(): string
    {
        return VoucherTemplate::class;
    }

    public function title(): string
    {
        return 'Rodzaje voucherów';
    }

    public function singular(): string
    {
        return 'rodzaj vouchera';
    }

    public function feature(): ?string
    {
        return 'vouchers';
    }

    public function description(): ?string
    {
        return 'Definicja produktu: typ (kwotowy, z ograniczeniem, pakietowy), reżim podatkowy MPV / SPV / PROMO, wartość, ważność, zasięg lokali i tryb realizacji.';
    }

    public function fields(Company $company): array
    {
        return [
            'name' => ['label' => 'Nazwa', 'rules' => ['required', 'string', 'max:120']],
            'description' => ['label' => 'Opis (sklep WWW)', 'type' => 'textarea'],
            'type' => ['label' => 'Typ', 'type' => 'select', 'options' => collect(VoucherType::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all(), 'rules' => ['required']],
            'tax_mode' => ['label' => 'Reżim podatkowy', 'type' => 'select', 'options' => collect(TaxMode::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all(), 'rules' => ['required'], 'hint' => 'MPV domyślnie dla bonów kwotowych. SPV tylko dla pakietów z jedną znaną stawką VAT.'],
            'vat_rate' => ['label' => 'Stawka VAT (tylko SPV)', 'type' => 'select', 'options' => [5 => '5%', 8 => '8%', 23 => '23%']],
            'face_value' => ['label' => 'Wartość nominalna (zł)', 'type' => 'money', 'hint' => 'Puste = kwota wybierana przy sprzedaży (in blanco).'],
            'amount_options' => ['label' => 'Proponowane kwoty w sklepie (zł)', 'type' => 'money_list', 'hint' => 'np. 100, 150, 200, 300'],
            'min_amount' => ['label' => 'Kwota minimalna (zł)', 'type' => 'money'],
            'max_amount' => ['label' => 'Kwota maksymalna (zł)', 'type' => 'money'],
            'price' => ['label' => 'Cena sprzedaży (zł)', 'type' => 'money', 'hint' => 'Puste = cena równa wartości. PROMO zawsze 0 zł.'],
            'clearing_value' => ['label' => 'Wartość rozliczeniowa PROMO (zł)', 'type' => 'money', 'hint' => 'Opcjonalna wartość wewnętrzna wykazywana osobno w clearingu.'],
            'validity_days' => ['label' => 'Ważność (dni)', 'type' => 'number', 'default' => 365, 'rules' => ['required', 'integer', 'min:1', 'max:3650']],
            'usage_mode' => ['label' => 'Tryb realizacji', 'type' => 'select', 'options' => ['MULTI' => 'Wielokrotna do wyczerpania salda', 'SINGLE' => 'Jednorazowa (bez reszty)'], 'rules' => ['required'], 'default' => 'MULTI'],
            'location_scope' => ['label' => 'Zasięg', 'type' => 'select', 'options' => ['ALL_LOCATIONS' => 'Wszystkie lokale sieci', 'SELECTED_LOCATIONS' => 'Wybrane lokale'], 'rules' => ['required'], 'default' => 'ALL_LOCATIONS'],
            'location_ids' => ['label' => 'Wybrane lokale', 'type' => 'multiselect', 'relation' => 'locations', 'options' => Location::forCompany($company)->where('is_virtual', false)->pluck('name', 'id')->all()],
            'scope_text' => ['label' => 'Zakres dozwolony (baner dla kelnera)', 'type' => 'text', 'hint' => 'np. TYLKO danie główne + deser'],
            'exclusions_text' => ['label' => 'Wykluczenia', 'type' => 'text', 'hint' => 'np. BEZ alkoholu i wyrobów tytoniowych'],
            'campaign_note' => ['label' => 'Notatka kampanii', 'type' => 'text'],
            'external_pos_category_ids' => ['label' => 'Kategorie POS (external_pos_category_ids)', 'type' => 'list', 'hint' => 'Pod automatyczną walidację w iD POS (Etap 3), rozdzielone przecinkami.'],
            'default_design_id' => ['label' => 'Domyślny wzór graficzny', 'type' => 'select', 'options' => VoucherDesign::forCompany($company)->pluck('name', 'id')->all()],
            'sold_online' => ['label' => 'Sprzedawany w sklepie WWW', 'type' => 'checkbox', 'default' => true],
            'sold_stationary' => ['label' => 'Sprzedawany w lokalu', 'type' => 'checkbox', 'default' => true],
            'active' => ['label' => 'Aktywny', 'type' => 'checkbox', 'default' => true],
        ];
    }

    public function columns(): array
    {
        return [
            'name' => ['Nazwa', fn ($m) => $m->name],
            'type' => ['Typ', fn ($m) => $m->type->label()],
            'tax' => ['Podatek', fn ($m) => $m->tax_mode->value.($m->vat_rate ? ' '.$m->vat_rate.'%' : '')],
            'value' => ['Wartość', fn ($m) => $m->face_value ? Money::format((int) $m->face_value) : 'dowolna'],
            'scope' => ['Zasięg', fn ($m) => $m->location_scope === 'ALL_LOCATIONS' ? 'cała sieć' : 'wybrane'],
            'active' => ['Aktywny', fn ($m) => $m->active ? 'tak' : 'nie'],
        ];
    }

    public function validateExtra(array $data, Company $company, ?Model $model): ?string
    {
        if (($data['tax_mode'] ?? '') === 'SPV' && empty($data['vat_rate'])) {
            return 'Dla bonu SPV wybierz stawkę VAT.';
        }
        if (($data['tax_mode'] ?? '') === 'MPV' && ! empty($data['vat_rate'])) {
            return 'Bon MPV nie ma stawki VAT przy sprzedaży — usuń stawkę.';
        }
        if (($data['location_scope'] ?? '') === 'SELECTED_LOCATIONS' && empty($data['location_ids'])) {
            return 'Wybierz co najmniej jeden lokal.';
        }

        return null;
    }

    public function fill(Model $model, array $data, Company $company): void
    {
        parent::fill($model, $data, $company);
        if ($model->tax_mode === TaxMode::Promo || $model->tax_mode === 'PROMO') {
            $model->price = 0;
        }
    }
}
