<?php

namespace App\Support;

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
                \chillerlan\QRCode\Data\QRMatrix::M_DATA_DARK => $dark,
                \chillerlan\QRCode\Data\QRMatrix::M_FINDER_DARK => $dark,
                \chillerlan\QRCode\Data\QRMatrix::M_ALIGNMENT_DARK => $dark,
                \chillerlan\QRCode\Data\QRMatrix::M_TIMING_DARK => $dark,
                \chillerlan\QRCode\Data\QRMatrix::M_FORMAT_DARK => $dark,
                \chillerlan\QRCode\Data\QRMatrix::M_VERSION_DARK => $dark,
                \chillerlan\QRCode\Data\QRMatrix::M_DARKMODULE => $dark,
                \chillerlan\QRCode\Data\QRMatrix::M_FINDER_DOT => $dark,
                \chillerlan\QRCode\Data\QRMatrix::M_DATA => $light,
                \chillerlan\QRCode\Data\QRMatrix::M_FINDER => $light,
                \chillerlan\QRCode\Data\QRMatrix::M_ALIGNMENT => $light,
                \chillerlan\QRCode\Data\QRMatrix::M_TIMING => $light,
                \chillerlan\QRCode\Data\QRMatrix::M_FORMAT => $light,
                \chillerlan\QRCode\Data\QRMatrix::M_VERSION => $light,
                \chillerlan\QRCode\Data\QRMatrix::M_QUIETZONE => $light,
                \chillerlan\QRCode\Data\QRMatrix::M_SEPARATOR => $light,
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
