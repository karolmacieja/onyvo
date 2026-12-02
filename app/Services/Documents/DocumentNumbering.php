<?php

namespace App\Services\Documents;

use App\Models\DocumentSequence;
use Illuminate\Support\Facades\DB;

/** Gapless numbering per legal entity, document type and month: NK/12/03/2026 (row lock on the sequence). */
final class DocumentNumbering
{
    private const PREFIX = [
        'NOTE' => 'NK',
        'CONFIRMATION' => 'PB',
        'INVOICE' => 'FV',
        'CORRECTION' => 'KOR',
        'INTERCOMPANY_NOTE' => 'NO',
    ];

    public static function next(int $legalEntityId, string $type, ?\DateTimeInterface $at = null): string
    {
        $at ??= now();
        $period = $at->format('Y-m');

        return DB::transaction(function () use ($legalEntityId, $type, $period, $at) {
            DB::table('document_sequences')->insertOrIgnore([
                'legal_entity_id' => $legalEntityId, 'type' => $type, 'period' => $period, 'last_number' => 0,
            ]);
            $row = DB::table('document_sequences')
                ->where(['legal_entity_id' => $legalEntityId, 'type' => $type, 'period' => $period])
                ->lockForUpdate()->first();
            $n = $row->last_number + 1;
            DB::table('document_sequences')->where('id', $row->id)->update(['last_number' => $n]);

            return sprintf('%s/%d/%s/%s', self::PREFIX[$type] ?? $type, $n, $at->format('m'), $at->format('Y'));
        });
    }
}
