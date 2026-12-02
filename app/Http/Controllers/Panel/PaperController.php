<?php

namespace App\Http\Controllers\Panel;

use App\Models\ImportBatch;
use App\Models\PaperSeries;
use App\Models\VoucherTemplate;
use App\Services\Vouchers\LegacyImporter;
use App\Services\Vouchers\VoucherIssuer;
use App\Support\Money;
use App\Support\Pdf;
use App\Support\Qr;
use Illuminate\Http\Request;

/** Paper blanks (series of GENERATED codes for the printing house) and legacy migration imports. */
class PaperController extends PanelController
{
    public function series()
    {
        $this->requireAdmin();

        return view('panel.paper.series', [
            'series' => PaperSeries::forCompany($this->company())->with('template')->withCount(['vouchers as active_count' => fn ($q) => $q->where('status', '!=', 'GENERATED')])->latest()->get(),
            'templates' => VoucherTemplate::forCompany($this->company())->where('active', true)->get(),
        ]);
    }

    public function generate(Request $request, VoucherIssuer $issuer)
    {
        $this->requireAdmin();
        $data = $request->validate(['template_id' => ['required', 'integer'], 'quantity' => ['required', 'integer', 'min:1', 'max:5000'],
            'face_value' => ['nullable', 'string', 'max:20'], 'name' => ['required', 'string', 'max:120']]);
        $template = VoucherTemplate::forCompany($this->company())->findOrFail($data['template_id']);
        $series = $issuer->generatePaperSeries($this->ctx($request), $template, (int) $data['quantity'], Money::parse($data['face_value'] ?? null), $data['name']);

        return redirect('/serie')->with('ok', "Wygenerowano {$series->quantity} kodów w stanie GENERATED (nieaktywne do sprzedaży).");
    }

    public function exportCsv(int $id)
    {
        $series = PaperSeries::forCompany($this->company())->findOrFail($id);

        return response()->streamDownload(function () use ($series) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['code', 'qr_payload', 'face_value', 'status'], ';');
            foreach ($series->vouchers()->orderBy('id')->cursor() as $v) {
                fputcsv($out, [$v->code, 'OVYLY:V:'.$v->code_normalized, $v->initial_value ? Money::decimal((int) $v->initial_value) : 'in blanco', $v->status->value], ';');
            }
            fclose($out);
        }, 'seria-'.$series->id.'.csv', ['Content-Type' => 'text/csv']);
    }

    public function printSheet(int $id)
    {
        $series = PaperSeries::forCompany($this->company())->with('template')->findOrFail($id);
        $vouchers = $series->vouchers()->orderBy('id')->limit(500)->get()->map(fn ($v) => ['code' => $v->code, 'qr' => Qr::pngDataUri('OVYLY:V:'.$v->code_normalized), 'value' => $v->initial_value]);
        $html = view('panel.paper.sheet', ['series' => $series, 'vouchers' => $vouchers, 'company' => $this->company()])->render();

        return response(Pdf::render($html), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="blankiety-'.$series->id.'.pdf"']);
    }

    public function imports()
    {
        $this->requireAdmin();

        return view('panel.paper.imports', ['batches' => ImportBatch::forCompany($this->company())->latest()->limit(50)->get()]);
    }

    public function upload(Request $request, LegacyImporter $importer)
    {
        $this->requireAdmin();
        $data = $request->validate(['mode' => ['required', 'in:IN_CIRCULATION,BLANK_POOL'], 'file' => ['required', 'file', 'max:10240']]);
        $file = $request->file('file');
        $rows = $importer->readFile($file->getRealPath(), $file->getClientOriginalName());
        $batch = $importer->dryRun($this->ctx($request), $data['mode'], $rows, $file->getClientOriginalName());

        return redirect('/import/'.$batch->id);
    }

    public function batch(int $id)
    {
        return view('panel.paper.batch', ['batch' => ImportBatch::forCompany($this->company())->findOrFail($id)]);
    }

    public function commit(Request $request, int $id, LegacyImporter $importer)
    {
        $this->requireAdmin();
        $importer->commit($this->ctx($request), ImportBatch::forCompany($this->company())->findOrFail($id));

        return back()->with('ok', 'Import zatwierdzony.');
    }

    public function rollback(Request $request, int $id, LegacyImporter $importer)
    {
        $this->requireAdmin();
        $importer->rollback($this->ctx($request), ImportBatch::forCompany($this->company())->findOrFail($id));

        return back()->with('ok', 'Import cofnięty.');
    }

    public function sample(string $mode)
    {
        $rows = $mode === 'BLANK_POOL'
            ? [['code', 'tax_type', 'initial_value', 'location_code', 'vat_rate', 'note'], ['STARY-0001', 'MPV', '', 'LOK-01', '', 'blankiet in blanco'], ['STARY-0002', 'MPV', '100', 'LOK-01', '', '']]
            : [['code', 'tax_type', 'initial_value', 'remaining_value', 'sold_at', 'expires_at', 'location_code', 'vat_rate', 'scope', 'restrictions', 'note'],
                ['AB-12345', 'MPV', '200', '150', '2026-03-01', '2027-03-01', 'LOK-01', '', 'ALL', '', 'stary system'],
                ['AB-12346', 'SPV', '300', '300', '2026-05-10', '2027-05-10', 'LOK-02', '8', 'LOK-01,LOK-02', 'BEZ alkoholu', '']];

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            foreach ($rows as $r) {
                fputcsv($out, $r, ';');
            }
            fclose($out);
        }, 'wzor-importu-'.strtolower($mode).'.csv', ['Content-Type' => 'text/csv']);
    }
}
