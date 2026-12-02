<?php

namespace App\Panel\Crud;

use App\Models\Company;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Declarative CRUD definition for simple company-owned resources of the panel.
 * Field types: text, textarea, number, money (grosze <-> zł), select, multiselect (belongsToMany sync),
 * checkbox, date, datetime, color, money_list (comma separated amounts -> JSON array of grosze), list (comma -> array).
 */
abstract class CrudResource
{
    abstract public function model(): string;

    abstract public function title(): string;

    abstract public function singular(): string;

    /** @return array<string, array{label:string, type?:string, rules?:array, options?:array, hint?:string, default?:mixed, relation?:string}> */
    abstract public function fields(Company $company): array;

    /** @return array<string, array{0:string, 1:callable}> */
    abstract public function columns(): array;

    public function feature(): ?string
    {
        return null;
    }

    public function description(): ?string
    {
        return null;
    }

    public function query(Company $company): Builder
    {
        return ($this->model())::query()->where('company_id', $company->id)->orderByDesc('id');
    }

    public function rules(Company $company, ?Model $model): array
    {
        $rules = [];
        foreach ($this->fields($company) as $name => $f) {
            $type = $f['type'] ?? 'text';
            $base = $f['rules'] ?? ['nullable'];
            $rules[$name] = match ($type) {
                'multiselect' => array_merge(['nullable', 'array'], []),
                'checkbox' => ['nullable', 'boolean'],
                'money', 'money_list' => array_merge(array_diff($base, ['integer', 'numeric']), ['nullable', 'string', 'max:200']),
                default => $base,
            };
            if ($type === 'multiselect') {
                $rules[$name.'.*'] = ['integer'];
            }
        }

        return $rules;
    }

    public function fill(Model $model, array $data, Company $company): void
    {
        foreach ($this->fields($company) as $name => $f) {
            $type = $f['type'] ?? 'text';
            if ($type === 'multiselect') {
                continue;
            }
            $v = $data[$name] ?? null;
            $model->{$name} = match ($type) {
                'money' => $v === null || $v === '' ? null : Money::parse($v),
                'money_list' => $v ? array_values(array_filter(array_map(fn ($x) => Money::parse(trim($x)), explode(',', $v)))) : null,
                'list' => $v ? array_values(array_filter(array_map('trim', explode(',', $v)))) : null,
                'checkbox' => (bool) $v,
                'number' => $v === null || $v === '' ? null : (int) $v,
                default => $v === '' ? null : $v,
            };
        }
        if ($model->getConnection()->getSchemaBuilder()->hasColumn($model->getTable(), 'company_id')) {
            $model->company_id = $company->id;
        }
    }

    public function afterSave(Model $model, array $data, Company $company): void
    {
        foreach ($this->fields($company) as $name => $f) {
            if (($f['type'] ?? '') === 'multiselect' && isset($f['relation'])) {
                $ids = array_map('intval', (array) ($data[$name] ?? []));
                $allowed = array_keys($f['options'] ?? []);
                $model->{$f['relation']}()->sync(array_values(array_intersect($ids, $allowed)));
            }
        }
    }

    /** Value shown in the edit form. */
    public function formValue(?Model $model, string $name, array $f): mixed
    {
        if (! $model) {
            return $f['default'] ?? null;
        }
        $type = $f['type'] ?? 'text';
        if ($type === 'multiselect' && isset($f['relation'])) {
            return $model->{$f['relation']}()->pluck($model->{$f['relation']}()->getRelated()->getTable().'.id')->all();
        }
        $v = $model->{$name};

        return match ($type) {
            'money' => $v === null ? null : Money::decimal((int) $v),
            'money_list' => $v ? implode(', ', array_map(fn ($x) => Money::decimal((int) $x), $v)) : null,
            'list' => is_array($v) ? implode(', ', $v) : $v,
            'datetime' => $v?->format('Y-m-d\TH:i'),
            'date' => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v,
            default => $v instanceof \BackedEnum ? $v->value : $v,
        };
    }

    public function validateExtra(array $data, Company $company, ?Model $model): ?string
    {
        return null;
    }
}
