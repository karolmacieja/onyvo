<?php

namespace App\Enums;

enum TxType: string
{
    case Issue = 'ISSUE';
    case Redeem = 'REDEEM';
    case Void = 'VOID';
    case Refund = 'REFUND';
    case Expire = 'EXPIRE';
    case MigrateImport = 'MIGRATE_IMPORT';
}
