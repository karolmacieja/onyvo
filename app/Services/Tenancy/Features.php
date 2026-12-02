<?php

namespace App\Services\Tenancy;

use App\Enums\Module;
use App\Models\Company;

/**
 * Two-level feature flags.
 *  Level 1 (SuperAdmin entitlements): Company::entitled_modules - hard limit of what was bought.
 *  Level 2 (company admin toggles): Company::disabled_features - modules or submodules switched off.
 * Switching off hides the feature everywhere (panel, scanner, shop, PWA) but never deletes data.
 */
final class Features
{
    public static function entitled(Company $company, string $module): bool
    {
        $root = explode('.', $module)[0];

        return in_array($root, $company->entitled_modules ?? [], true) || in_array($root, Module::standard(), true);
    }

    public static function enabled(Company $company, string $feature): bool
    {
        if (! self::entitled($company, $feature)) {
            return false;
        }
        $disabled = $company->disabled_features ?? [];
        $root = explode('.', $feature)[0];

        return ! in_array($root, $disabled, true) && ! in_array($feature, $disabled, true);
    }

    /** @return array<string, array{label: string, entitled: bool, enabled: bool, submodules: array}> */
    public static function matrix(Company $company): array
    {
        $out = [];
        foreach (Module::cases() as $m) {
            $subs = [];
            foreach ($m->submodules() as $key => $label) {
                $subs[$key] = ['label' => $label, 'enabled' => self::enabled($company, $key)];
            }
            $out[$m->value] = [
                'label' => $m->label(),
                'entitled' => self::entitled($company, $m->value),
                'enabled' => self::enabled($company, $m->value),
                'submodules' => $subs,
            ];
        }

        return $out;
    }

    public static function setEnabled(Company $company, string $feature, bool $enabled): void
    {
        $disabled = collect($company->disabled_features ?? [])->reject(fn ($f) => $f === $feature);
        if (! $enabled) {
            $disabled->push($feature);
        }
        $company->disabled_features = $disabled->values()->all();
        $company->save();
    }
}
