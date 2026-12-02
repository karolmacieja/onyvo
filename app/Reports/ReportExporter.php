<?php

namespace App\Reports;

use App\Support\Money;
use App\Support\Pdf;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Display / print (HTML), PDF, XLSX and CSV for every report. */
final class ReportExporter
{
    public static function cell(mixed $value, string $type, bool $forHuman = true): string|int|float|null
    {
        if ($value === null || $value === '') {
            return $forHuman ? '' : null;
        }

        return match ($type) {
            'money' => $forHuman ? Money::format((int) $value) : (float) Money::decimal((int) $value),
            'int' => (int) $value,
            'percent' => $forHuman ? number_format((float) $value, 1, ',', ' ').' %' : (float) $value,
            'date' => substr((string) $value, 0, 10),
            'datetime' => substr((string) $value, 0, 16),
            default => (string) $value,
        };
    }

    public function csv(string $title, ReportResult $r): StreamedResponse
    {
        return response()->streamDownload(function () use ($r) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($r->sections as $s) {
                if ($s['title']) {
                    fputcsv($out, [$s['title']], ';');
                }
                fputcsv($out, array_map(fn ($c) => $c[0], $s['columns']), ';');
                foreach (array_merge($s['rows'], $s['totals'] ? [$s['totals']] : []) as $row) {
                    fputcsv($out, array_map(fn ($k, $c) => str_replace('.', ',', (string) self::cell($row[$k] ?? null, $c[1], false)), array_keys($s['columns']), $s['columns']), ';');
                }
                fputcsv($out, [], ';');
            }
            fclose($out);
        }, $this->filename($title, 'csv'), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function xlsx(string $title, ReportResult $r): StreamedResponse
    {
        return response()->streamDownload(function () use ($title, $r) {
            $tmp = tempnam(sys_get_temp_dir(), 'rep');
            $writer = new XlsxWriter;
            $writer->openToFile($tmp);
            $writer->addRow(Row::fromValues([$title]));
            foreach ($r->summary as $label => [$v, $t]) {
                $writer->addRow(Row::fromValues([$label, self::cell($v, $t, false)]));
            }
            foreach ($r->sections as $s) {
                $writer->addRow(Row::fromValues([]));
                if ($s['title']) {
                    $writer->addRow(Row::fromValues([$s['title']]));
                }
                $writer->addRow(Row::fromValues(array_map(fn ($c) => $c[0], array_values($s['columns']))));
                foreach (array_merge($s['rows'], $s['totals'] ? [$s['totals']] : []) as $row) {
                    $writer->addRow(Row::fromValues(array_map(fn ($k, $c) => self::cell($row[$k] ?? null, $c[1], false), array_keys($s['columns']), $s['columns'])));
                }
            }
            $writer->close();
            readfile($tmp);
            @unlink($tmp);
        }, $this->filename($title, 'xlsx'), ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function pdf(string $title, ReportResult $r, array $meta): Response
    {
        $html = view('reports.print', ['title' => $title, 'result' => $r, 'meta' => $meta, 'forPdf' => true])->render();
        $wide = collect($r->sections)->max(fn ($s) => count($s['columns'])) > 6;

        return response(Pdf::render($html, 'A4', $wide ? 'landscape' : 'portrait'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->filename($title, 'pdf').'"',
        ]);
    }

    /** Rendered file for e-mail attachments: [content, filename, mime]. */
    public function render(string $format, string $title, ReportResult $r, array $meta): array
    {
        $response = match ($format) {
            'csv' => $this->csv($title, $r),
            'xlsx' => $this->xlsx($title, $r),
            default => $this->pdf($title, $r, $meta),
        };
        if ($response instanceof StreamedResponse) {
            ob_start();
            $response->sendContent();
            $content = (string) ob_get_clean();
        } else {
            $content = (string) $response->getContent();
        }
        $mime = ['csv' => 'text/csv', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'][$format] ?? 'application/pdf';

        return [$content, $this->filename($title, in_array($format, ['csv', 'xlsx'], true) ? $format : 'pdf'), $mime];
    }

    private function filename(string $title, string $ext): string
    {
        return Str::slug($title).'-'.now()->format('Ymd-His').'.'.$ext;
    }
}
