<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportSubscription extends Model
{
    public const FREQUENCIES = ['DAILY' => 'codziennie (wczoraj)', 'WEEKLY' => 'co tydzień w poniedziałek (poprzedni tydzień)', 'MONTHLY' => '1. dnia miesiąca (poprzedni miesiąc)'];

    protected function casts(): array
    {
        return ['last_sent_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(PanelUser::class, 'panel_user_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
