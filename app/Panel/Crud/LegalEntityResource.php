<?php

namespace App\Panel\Crud;

use App\Models\Company;
use App\Models\LegalEntity;
use App\Support\Codes;
use Illuminate\Database\Eloquent\Model;

class LegalEntityResource extends CrudResource
{
    public function model(): string
    {
        return LegalEntity::class;
    }

    public function title(): string
    {
        return 'Spółki (podmioty prawne)';
    }

    public function singular(): string
    {
        return 'spółkę';
    }

    public function description(): ?string
    {
        return 'Podmioty z własnym NIP. Każdy lokal należy do jednej spółki — to podstawa clearingu spółkowego i not obciążeniowych.';
    }

    public function fields(Company $company): array
    {
        return [
            'name' => ['label' => 'Nazwa', 'rules' => ['required', 'string', 'max:160']],
            'nip' => ['label' => 'NIP', 'rules' => ['required', 'string', 'max:20']],
            'regon' => ['label' => 'REGON'],
            'address' => ['label' => 'Adres'],
            'bank_account' => ['label' => 'Rachunek bankowy (do rozliczeń clearingu)'],
            'vat_payer' => ['label' => 'Czynny podatnik VAT', 'type' => 'checkbox', 'default' => true],
        ];
    }

    public function validateExtra(array $data, Company $company, ?Model $model): ?string
    {
        if (! Codes::validNip($data['nip'] ?? '')) {
            return 'Nieprawidłowy NIP (suma kontrolna).';
        }
        $nip = preg_replace('/\D/', '', $data['nip']);
        $dup = LegalEntity::forCompany($company)->where('nip', $nip)->when($model, fn ($q) => $q->whereKeyNot($model->id))->exists();

        return $dup ? 'Spółka z tym NIP-em już istnieje.' : null;
    }

    public function fill(Model $model, array $data, Company $company): void
    {
        parent::fill($model, $data, $company);
        $model->nip = preg_replace('/\D/', '', (string) $model->nip);
    }

    public function columns(): array
    {
        return [
            'name' => ['Nazwa', fn ($m) => $m->name],
            'nip' => ['NIP', fn ($m) => $m->nip],
            'locations' => ['Lokale', fn ($m) => $m->locations()->pluck('name')->implode(', ')],
        ];
    }
}
