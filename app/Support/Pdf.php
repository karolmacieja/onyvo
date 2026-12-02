<?php

namespace App\Support;

use Dompdf\Dompdf;
use Dompdf\Options;

final class Pdf
{
    /** @param string|array{0: float, 1: float} $paper "A4" or [width_pt, height_pt] */
    public static function render(string $html, string|array $paper = 'A4', string $orientation = 'portrait'): string
    {
        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setChroot([base_path(), storage_path('app')]);
        $options->setFontDir(storage_path('app/dompdf-fonts'));
        $options->setFontCache(storage_path('app/dompdf-fonts'));
        if (! is_dir(storage_path('app/dompdf-fonts'))) {
            @mkdir(storage_path('app/dompdf-fonts'), 0775, true);
        }
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper(is_array($paper) ? [0, 0, $paper[0], $paper[1]] : $paper, $orientation);
        $dompdf->render();

        return (string) $dompdf->output();
    }

    public static function mm(float $mm): float
    {
        return $mm * 72 / 25.4;
    }
}
