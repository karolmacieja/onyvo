<?php

namespace App\Services\Vouchers;

use App\Enums\TaxMode;
use App\Enums\TxType;
use App\Enums\VoucherStatus;
use App\Exceptions\DomainException;
use App\Models\Company;
use App\Models\ImportBatch;
use App\Models\Location;
use App\Models\Voucher;
use App\Models\VoucherTemplate;
use App\Services\Audit;
use App\Services\OperationContext;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;

/**
 * Migration of vouchers from the previous system.
 *
 * Mode A (IN_CIRCULATION): vouchers already sold. Ledger event MIGRATE_IMPORT (is_legacy = true) loads the
 * remaining balance without touching today's cash report; later redemptions go through clearing as usual.
 * Mode B (BLANK_POOL): printed but unsold blanks, imported as GENERATED and activated at sale (ISSUE).
 *
 * Flow: dry run (validation report) -> commit -> optional rollback while no voucher of the batch was used.
 * Columns (header row, case-insensitive): code, tax_type (MPV|SPV|PROMO), initial_value, remaining_value,
 * sold_at, expires_at, location_code, vat_rate, scope (ALL|code,code), restrictions, note, template_id.
 */
final class LegacyImporter
{
    public function __construct(private readonly VoucherLedger $ledger, private readonly VoucherIssuer $issuer) {}

    /** @return array<int, array<string, string>> */
    public function readFile(string $path, string $originalName): array
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($ext === 'xlsx') {
            $reader = new XlsxReader();
        } elseif (in_array($ext, ['csv', 'txt'], true)) {
            $first = (string) file_get_contents($path, false, null, 0, 2000);
            $options = new CsvOptions();
            $options->FIELD_DELIMITER = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
            $reader = new CsvReader($options);
        } else {
            throw DomainException::make('import.format', 'Obsługiwane formaty: CSV, XLSX.');
        }
        $rows = [];
        $reader->open($path);
        $header = null;
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $cells = array_map(fn ($c) => $c instanceof \DateTimeInterface ? $c->format('Y-m-d') : trim((string) $c), $row->toArray());
                if ($header === null) {
                    $header = array_map(fn ($h) => strtolower(preg_replace('/[^a-z_]/i', '', str_replace(' ', '_', $h))), $cells);
                    continue;
                }
                if (implode('', $cells) === '') {
                    continue;
                }
                $rows[] = array_combine($header, array_pad(array_slice($cells, 0, count($header)), count($header), ''));
            }
            break;
        }
        $reader->close();

        return $rows;
    }

    /** Validate and store a dry-run batch (nothing touches vouchers yet). */
    public function dryRun(OperationContext $ctx, string $mode, array $rows, ?string $filename = null): ImportBatch
    {
        if (! in_array($mode, [ImportBatch::IN_CIRCULATION, ImportBatch::BLANK_POOL], true)) {
            throw DomainException::make('import.mode', 'Nieznany tryb importu.');
        }
        $company = $ctx->company;
        $locations = Location::forCompany($company)->get()->keyBy(fn ($l) => strtoupper($l->code));
        $errors = [];
        $valid = [];
        $seen = [];
        foreach ($rows as $i => $row) {
            $line = $i + 2;
            try {
                $valid[] = $this->normalizeRow($company, $mode, $row, $locations, $seen);
            } catch (Throwable $e) {
                $errors[] = ['line' => $line, 'code' => $row['code'] ?? '', 'error' => $e->getMessage()];
            }
        }

        return ImportBatch::create([
            'company_id' => $company->id,
            'mode' => $mode,
            'filename' => $filename,
            'status' => 'DRY_RUN',
            'rows_total' => count($rows),
            'rows_valid' => count($valid),
            'errors' => $errors,
            'payload' => $valid,
            'created_by' => $ctx->panelUser?->id,
        ]);
    }

    public function commit(OperationContext $ctx, ImportBatch $batch): ImportBatch
    {
        if ($batch->company_id !== $ctx->company->id || $batch->status !== 'DRY_RUN') {
            throw DomainException::make('import.state', 'Tę paczkę można zatwierdzić tylko po weryfikacji (dry-run).');
        }
        if (! empty($batch->errors)) {
            throw DomainException::make('import.errors', 'Popraw błędy w pliku przed zatwierdzeniem importu.');
        }

        return DB::transaction(function () use ($ctx, $batch) {
            foreach ($batch->payload as $row) {
                if (Voucher::where('company_id', $ctx->company->id)->where('code_normalized', $row['code_normalized'])->exists()) {
                    throw DomainException::make('import.duplicate', 'Kod '.$row['code'].' pojawił się w międzyczasie w systemie.');
                }
                $this->importRow($ctx, $batch, $row);
            }
            $batch->status = 'COMMITTED';
            $batch->committed_at = now();
            $batch->save();
            Audit::log($ctx, 'import.committed', $batch, data: ['rows' => $batch->rows_valid, 'mode' => $batch->mode]);

            return $batch;
        });
    }

    /** Undo a wrongly uploaded batch, allowed only while no voucher of it was used/activated. */
    public function rollback(OperationContext $ctx, ImportBatch $batch): void
    {
        if ($batch->company_id !== $ctx->company->id || $batch->status !== 'COMMITTED') {
            throw DomainException::make('import.state', 'Cofnąć można tylko zatwierdzoną paczkę.');
        }
        $ids = $batch->vouchers()->pluck('id');
        $used = DB::table('voucher_transactions')->whereIn('voucher_id', $ids)
            ->where('type', '!=', TxType::MigrateImport->value)->exists();
        if ($used) {
            throw DomainException::make('import.used', 'Nie można cofnąć importu — część voucherów została już użyta lub aktywowana.');
        }
        DB::transaction(function () use ($ctx, $batch) {
            // Ledger stays append-only: imported vouchers are cancelled with a reversing entry, not deleted.
            foreach ($batch->vouchers()->get() as $v) {
                if ($v->status === VoucherStatus::Generated) {
                    $v->status = VoucherStatus::Cancelled;
                    $v->save();
                    continue;
                }
                $this->ledger->record($ctx, $v->id, TxType::Void, 'import-rollback:'.$v->id, fn (Voucher $locked) => [
                    'amount' => -(int) $locked->balance,
                    'clearing_value' => 0,
                    'status' => VoucherStatus::Cancelled,
                    'note' => 'Cofnięcie importu #'.$batch->id,
                ]);
            }
            $batch->status = 'ROLLED_BACK';
            $batch->rolled_back_at = now();
            $batch->save();
            Audit::log($ctx, 'import.rolled_back', $batch);
        });
    }

    /**
     * "Migracja w locie" at the counter: a manager registers an old paper voucher from outside the records
     * (after checking authenticity) so it can be redeemed immediately. Fully audited.
     */
    public function migrateOnTheFly(OperationContext $ctx, array $data): Voucher
    {
        if (! $ctx->isManager()) {
            throw DomainException::make('auth.manager_required', 'Migracja w locie wymaga PIN-u managera.', 403);
        }
        $row = $this->normalizeRow($ctx->company, ImportBatch::IN_CIRCULATION, [
            'code' => $data['code'] ?? '',
            'tax_type' => $data['tax_type'] ?? 'MPV',
            'initial_value' => $data['initial_value'] ?? '',
            'remaining_value' => $data['remaining_value'] ?? ($data['initial_value'] ?? ''),
            'expires_at' => $data['expires_at'] ?? '',
            'location_code' => $ctx->location?->code ?? '',
            'note' => 'Migracja w locie: '.($data['note'] ?? ''),
        ], Location::forCompany($ctx->company)->get()->keyBy(fn ($l) => strtoupper($l->code)), $seen);

        return DB::transaction(function () use ($ctx, $row) {
            $voucher = $this->importRow($ctx, null, $row);
            Audit::log($ctx, 'import.on_the_fly', $voucher, $row['note'] ?? null, ['remaining' => $row['remaining_value']]);

            return $voucher;
        });
    }

    private function importRow(OperationContext $ctx, ?ImportBatch $batch, array $row): Voucher
    {
        $template = $row['template_id'] ? VoucherTemplate::find($row['template_id']) : null;
        $location = $row['location_id'] ? Location::find($row['location_id']) : null;
        $voucher = $this->issuer->newVoucher($ctx->company, $template, [
            'code' => $row['code'],
            'status' => VoucherStatus::Generated,
            'type' => $template?->type ?? 'MONETARY',
            'tax_mode' => TaxMode::from($row['tax_mode']),
            'vat_rate' => $row['vat_rate'],
            'channel' => $batch?->mode === ImportBatch::BLANK_POOL ? Voucher::CHANNEL_PAPER : Voucher::CHANNEL_LEGACY,
            'is_legacy' => $batch?->mode !== ImportBatch::BLANK_POOL,
            'legacy_tax_type' => $row['tax_mode'],
            'initial_value' => $row['initial_value'],
            'issuing_location_id' => $location?->id,
            'issuing_legal_entity_id' => $location?->legal_entity_id,
            'expires_at' => $row['expires_at'] ? Carbon::parse($row['expires_at'])->endOfDay() : null,
            'location_scope' => $row['scope_codes'] ? 'SELECTED_LOCATIONS' : 'ALL_LOCATIONS',
            'exclusions_text' => $row['restrictions'] ?: $template?->exclusions_text,
            'campaign_note' => $row['note'] ?: null,
            'import_batch_id' => $batch?->id,
        ]);
        // Keep the original code as printed (normalization only for lookups).
        $voucher->code = $row['code'];
        $voucher->save();
        if ($row['scope_codes']) {
            $voucher->locations()->sync(Location::forCompany($ctx->company)->whereIn('code', $row['scope_codes'])->pluck('id'));
        }
        if ($batch?->mode !== ImportBatch::BLANK_POOL) {
            $this->ledger->record(new OperationContext($ctx->company, $location, panelUser: $ctx->panelUser, staff: $ctx->staff, device: $ctx->device),
                $voucher->id, TxType::MigrateImport, 'import:'.$voucher->id, fn () => [
                    'amount' => $row['remaining_value'],
                    'paid_amount' => 0, // money was received in the old system: not part of today's cash report
                    'clearing_value' => 0,
                    'payment_method' => 'NONE',
                    'is_legacy' => true,
                    'note' => $row['sold_at'] ? 'Sprzedaż pierwotna: '.$row['sold_at'] : null,
                ]);
        }

        return $voucher->refresh();
    }

    private function normalizeRow(Company $company, string $mode, array $row, $locations, ?array &$seen): array
    {
        $seen ??= [];
        $code = trim((string) ($row['code'] ?? $row['kod'] ?? ''));
        $normalized = Voucher::normalizeCode($code);
        if (strlen($normalized) < 3) {
            throw new \RuntimeException('Brak lub zbyt krótki kod.');
        }
        if (isset($seen[$normalized])) {
            throw new \RuntimeException('Duplikat kodu w pliku.');
        }
        $seen[$normalized] = true;
        if (Voucher::where('company_id', $company->id)->where('code_normalized', $normalized)->exists()) {
            throw new \RuntimeException('Kod już istnieje w systemie.');
        }
        $tax = strtoupper(trim((string) ($row['tax_type'] ?? $row['typ'] ?? 'MPV'))) ?: 'MPV';
        if (! in_array($tax, ['MPV', 'SPV', 'PROMO'], true)) {
            throw new \RuntimeException('Typ podatkowy musi być MPV, SPV lub PROMO.');
        }
        $initial = Money::parse($row['initial_value'] ?? $row['wartosc'] ?? '') ?? 0;
        $remaining = Money::parse($row['remaining_value'] ?? $row['saldo'] ?? '') ?? $initial;
        if ($mode === ImportBatch::IN_CIRCULATION) {
            if ($initial <= 0 && $tax !== 'PROMO') {
                throw new \RuntimeException('Wartość pierwotna musi być dodatnia.');
            }
            if ($remaining <= 0 || $remaining > max($initial, $remaining) || ($initial > 0 && $remaining > $initial)) {
                throw new \RuntimeException('Pozostałe saldo musi być dodatnie i nie większe niż wartość pierwotna.');
            }
        }
        $expires = trim((string) ($row['expires_at'] ?? $row['data_waznosci'] ?? ''));
        if ($expires !== '') {
            $date = $this->parseDate($expires) ?? throw new \RuntimeException('Nieprawidłowa data ważności.');
            if ($mode === ImportBatch::IN_CIRCULATION && $date->isPast()) {
                throw new \RuntimeException('Voucher jest już przeterminowany.');
            }
            $expires = $date->toDateString();
        } elseif ($mode === ImportBatch::IN_CIRCULATION) {
            throw new \RuntimeException('Brak daty ważności.');
        }
        $locCode = strtoupper(trim((string) ($row['location_code'] ?? $row['lokal'] ?? '')));
        $location = $locCode !== '' ? ($locations[$locCode] ?? throw new \RuntimeException('Nieznany kod lokalu '.$locCode.'.')) : null;
        $scope = strtoupper(trim((string) ($row['scope'] ?? 'ALL')));
        $scopeCodes = null;
        if ($scope !== '' && $scope !== 'ALL' && $scope !== 'ALL_LOCATIONS') {
            $scopeCodes = array_values(array_filter(array_map('trim', explode(',', $scope))));
            foreach ($scopeCodes as $sc) {
                if (! isset($locations[$sc])) {
                    throw new \RuntimeException('Nieznany lokal w zasięgu: '.$sc.'.');
                }
            }
        }
        $vat = trim((string) ($row['vat_rate'] ?? ''));
        if ($tax === 'SPV' && ! in_array($vat, ['5', '8', '23'], true)) {
            throw new \RuntimeException('Dla SPV podaj stawkę VAT (5, 8 lub 23).');
        }
        $templateId = (int) ($row['template_id'] ?? 0) ?: null;
        if ($templateId && ! VoucherTemplate::forCompany($company)->whereKey($templateId)->exists()) {
            throw new \RuntimeException('Nieznany szablon '.$templateId.'.');
        }

        return [
            'code' => $code,
            'code_normalized' => $normalized,
            'tax_mode' => $tax,
            'vat_rate' => $tax === 'SPV' ? (int) $vat : null,
            'initial_value' => $initial,
            'remaining_value' => $mode === ImportBatch::IN_CIRCULATION ? $remaining : 0,
            'sold_at' => trim((string) ($row['sold_at'] ?? '')) ?: null,
            'expires_at' => $expires ?: null,
            'location_id' => $location?->id,
            'scope_codes' => $scopeCodes,
            'restrictions' => trim((string) ($row['restrictions'] ?? '')),
            'note' => trim((string) ($row['note'] ?? '')),
            'template_id' => $templateId,
        ];
    }

    private function parseDate(string $value): ?Carbon
    {
        foreach (['Y-m-d', 'd.m.Y', 'd-m-Y', 'd/m/Y', 'Y/m/d'] as $f) {
            try {
                $d = Carbon::createFromFormat('!'.$f, $value);
                if ($d && $d->format($f) === $value) {
                    return $d;
                }
            } catch (Throwable) {
            }
        }

        return null;
    }
}
