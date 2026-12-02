<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/** Graphic design of a voucher (fonts, colors, background, element layout). */
class VoucherDesign extends Model
{
    use BelongsToCompany;

    protected $attributes = ['active' => true];

    public const ELEMENTS = ['logo', 'title', 'amount', 'qr', 'code', 'expiry', 'dedication', 'recipient', 'locations', 'footer'];

    protected function casts(): array
    {
        return ['config' => 'array', 'template_ids' => 'array', 'active' => 'boolean', 'is_default' => 'boolean'];
    }

    public static function defaultConfig(): array
    {
        return [
            'width_mm' => 210,
            'height_mm' => 99,
            'background_color' => '#14232B',
            'accent_color' => '#45D6AF',
            'text_color' => '#FFFFFF',
            'fonts' => ['heading' => 'DejaVu Sans', 'body' => 'DejaVu Sans', 'dedication' => 'DejaVu Serif'],
            'title' => 'Voucher podarunkowy',
            'footer' => 'Voucher na okaziciela. Szczegóły i regulamin w lokalu.',
            'elements' => [
                'logo' => ['x' => 6, 'y' => 8, 'size' => 10, 'visible' => true],
                'title' => ['x' => 6, 'y' => 22, 'size' => 22, 'weight' => 'bold', 'align' => 'left', 'visible' => true],
                'amount' => ['x' => 6, 'y' => 40, 'size' => 34, 'weight' => 'bold', 'align' => 'left', 'visible' => true],
                'dedication' => ['x' => 6, 'y' => 62, 'size' => 11, 'weight' => 'normal', 'align' => 'left', 'visible' => true],
                'recipient' => ['x' => 6, 'y' => 56, 'size' => 11, 'weight' => 'bold', 'align' => 'left', 'visible' => true],
                'qr' => ['x' => 168, 'y' => 14, 'size' => 32, 'visible' => true],
                'code' => ['x' => 163, 'y' => 50, 'size' => 9, 'weight' => 'bold', 'align' => 'center', 'visible' => true],
                'expiry' => ['x' => 6, 'y' => 80, 'size' => 9, 'weight' => 'normal', 'align' => 'left', 'visible' => true],
                'locations' => ['x' => 6, 'y' => 85, 'size' => 8, 'weight' => 'normal', 'align' => 'left', 'visible' => true],
                'footer' => ['x' => 6, 'y' => 91, 'size' => 7, 'weight' => 'normal', 'align' => 'left', 'visible' => true],
            ],
        ];
    }

    public function cfg(string $key, mixed $default = null): mixed
    {
        return data_get(array_replace_recursive(self::defaultConfig(), $this->config ?? []), $key, $default);
    }

    public function mergedConfig(): array
    {
        return array_replace_recursive(self::defaultConfig(), $this->config ?? []);
    }

    /** Active and within its seasonal window (MM-DD, may wrap around the new year). */
    public function isAvailableOn(CarbonInterface $date, ?int $templateId = null): bool
    {
        if (! $this->active) {
            return false;
        }
        if ($templateId !== null && ! empty($this->template_ids) && ! in_array($templateId, $this->template_ids, false)) {
            return false;
        }
        if (! $this->season_from || ! $this->season_to) {
            return true;
        }
        $d = $date->format('m-d');

        return $this->season_from <= $this->season_to
            ? $d >= $this->season_from && $d <= $this->season_to
            : $d >= $this->season_from || $d <= $this->season_to;
    }
}
