<?php

namespace App\Models\Concerns;

use LogicException;

/** Ledger rows are never updated or deleted (also enforced by database triggers on MySQL/MariaDB). */
trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(fn () => throw new LogicException(static::class.' is append-only'));
        static::deleting(fn () => throw new LogicException(static::class.' is append-only'));
    }
}
