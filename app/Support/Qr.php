<?php

namespace App\Support;

use chillerlan\QRCode\Data\QRMatrix;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

final class Qr
{
    /** Inline SVG markup. */
    public static function svg(string $data, string $dark = '#14232B', string $light = '#FFFFFF'): string
    {
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64' => false,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
            'drawLightModules' => true,
            'svgAddXmlHeader' => false,
            'moduleValues' => [
                QRMatrix::M_DATA_DARK => $dark,
                QRMatrix::M_FINDER_DARK => $dark,
                QRMatrix::M_ALIGNMENT_DARK => $dark,
                QRMatrix::M_TIMING_DARK => $dark,
                QRMatrix::M_FORMAT_DARK => $dark,
                QRMatrix::M_VERSION_DARK => $dark,
                QRMatrix::M_DARKMODULE => $dark,
                QRMatrix::M_FINDER_DOT => $dark,
                QRMatrix::M_DATA => $light,
                QRMatrix::M_FINDER => $light,
                QRMatrix::M_ALIGNMENT => $light,
                QRMatrix::M_TIMING => $light,
                QRMatrix::M_FORMAT => $light,
                QRMatrix::M_VERSION => $light,
                QRMatrix::M_QUIETZONE => $light,
                QRMatrix::M_SEPARATOR => $light,
            ],
        ]);

        return (new QRCode($options))->render($data);
    }

    /** PNG data URI (for PDFs: dompdf renders raster images reliably). */
    public static function pngDataUri(string $data): string
    {
        $options = new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'outputBase64' => true,
            'scale' => 8,
            'quietzoneSize' => 2,
        ]);

        return (new QRCode($options))->render($data);
    }
}
