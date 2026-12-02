<?php

namespace App\Services\Vouchers;

use App\Models\Company;
use App\Models\DesignFont;
use App\Models\Voucher;
use App\Models\VoucherDesign;
use App\Support\Codes;
use App\Support\Hosts;
use App\Support\Money;
use App\Support\Pdf;
use App\Support\Qr;

/** Renders a voucher with its graphic design: HTML (live preview, PWA) and PDF (e-mail, print). */
final class VoucherRenderer
{
    public const BUILTIN_FONTS = ['DejaVu Sans', 'DejaVu Serif', 'DejaVu Sans Mono'];

    /** Data for the design template; $voucher = null renders a sample for the live preview. */
    public function viewData(Company $company, ?VoucherDesign $design, ?Voucher $voucher, bool $forPdf, array $sample = []): array
    {
        $design ??= new VoucherDesign(['config' => VoucherDesign::defaultConfig(), 'company_id' => $company->id]);
        $cfg = $design->mergedConfig();
        $code = $voucher ? $voucher->code : ($sample['code'] ?? 'ABCD-EFGH-JKMN');
        $qrPayload = 'OVYLY:V:'.Voucher::normalizeCode($code);

        $amountText = $voucher
            ? ($voucher->type->value === 'ITEM_PACKAGE' ? ($voucher->template?->name ?? 'Pakiet') : Money::format((int) $voucher->initial_value))
            : ($sample['amount'] ?? '200,00 zł');

        $locations = null;
        if ($voucher && $voucher->location_scope === 'SELECTED_LOCATIONS') {
            $locations = 'Ważny w: '.$voucher->locations()->pluck('name')->implode(', ');
        } elseif (! $voucher) {
            $locations = $sample['locations'] ?? 'Ważny we wszystkich lokalach sieci';
        } else {
            $locations = 'Ważny we wszystkich lokalach '.$company->displayName();
        }

        return [
            'company' => $company,
            'design' => $design,
            'cfg' => $cfg,
            'forPdf' => $forPdf,
            'fontFaces' => $this->fontFaces($company, $cfg, $forPdf),
            'logo' => $this->logoSrc($company, $design, $forPdf),
            'background' => $this->backgroundSrc($design, $forPdf),
            'title' => $voucher?->template?->name && $voucher->type->value === 'ITEM_PACKAGE' ? $cfg['title'] : $cfg['title'],
            'amountText' => $amountText,
            'code' => $code,
            'qr' => $forPdf ? Qr::pngDataUri($qrPayload) : Qr::svg($qrPayload, '#000000', '#FFFFFF'),
            'expiry' => $voucher?->expires_at ? 'Ważny do: '.$voucher->expires_at->format('d.m.Y') : ($voucher ? '' : 'Ważny do: 31.12.2027'),
            'dedication' => $voucher ? $voucher->dedication : ($sample['dedication'] ?? 'Wszystkiego najlepszego!'),
            'recipient' => $voucher ? $voucher->recipient_name : ($sample['recipient'] ?? 'Dla: Anny'),
            'locations' => $locations,
            'scope' => $voucher?->scope_text,
            'footer' => $cfg['footer'],
            'url' => $voucher ? Hosts::url(Hosts::tenant($company->slug), 'v/'.$voucher->public_token) : null,
        ];
    }

    public function html(Company $company, ?VoucherDesign $design, ?Voucher $voucher, array $sample = []): string
    {
        return view('vouchers.design', $this->viewData($company, $design, $voucher, false, $sample))->render();
    }

    public function pdf(Voucher $voucher): string
    {
        $company = $voucher->company;
        $data = $this->viewData($company, $voucher->design, $voucher, true);
        $html = view('vouchers.design-pdf', $data)->render();

        return Pdf::render($html, [Pdf::mm($data['cfg']['width_mm']), Pdf::mm($data['cfg']['height_mm'])]);
    }

    public function previewPdf(Company $company, VoucherDesign $design): string
    {
        $data = $this->viewData($company, $design, null, true);

        return Pdf::render(view('vouchers.design-pdf', $data)->render(), [Pdf::mm($data['cfg']['width_mm']), Pdf::mm($data['cfg']['height_mm'])]);
    }

    /** @return string[] font families usable in designs of this company */
    public static function availableFonts(Company $company): array
    {
        return array_values(array_unique(array_merge(self::BUILTIN_FONTS,
            DesignFont::forCompany($company)->pluck('family')->all())));
    }

    private function fontFaces(Company $company, array $cfg, bool $forPdf): string
    {
        $wanted = array_values(array_unique(array_values($cfg['fonts'] ?? [])));
        $css = '';
        foreach (DesignFont::forCompany($company)->whereIn('family', $wanted)->get() as $font) {
            $path = storage_path('app/'.$font->path);
            if (! is_file($path)) {
                continue;
            }
            $src = $forPdf ? $path : 'data:font/'.$font->format.';base64,'.base64_encode((string) file_get_contents($path));
            $fmt = ['ttf' => 'truetype', 'otf' => 'opentype', 'woff2' => 'woff2'][$font->format] ?? 'truetype';
            $css .= "@font-face{font-family:'".addslashes($font->family)."';src:url('".$src."') format('".$fmt."');}\n";
        }

        return $css;
    }

    private function logoSrc(Company $company, VoucherDesign $design, bool $forPdf): ?string
    {
        $path = $design->logo_path ?: $company->brand('logo_path');

        return $path ? $this->imageSrc($path) : null;
    }

    private function backgroundSrc(VoucherDesign $design, bool $forPdf): ?string
    {
        return $design->background_path ? $this->imageSrc($design->background_path) : null;
    }

    private function imageSrc(string $relative): ?string
    {
        $full = storage_path('app/public/'.$relative);
        if (! is_file($full)) {
            return null;
        }
        $mime = mime_content_type($full) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($full));
    }

    public static function prettyCode(string $code): string
    {
        return Codes::pretty(Voucher::normalizeCode($code));
    }
}
