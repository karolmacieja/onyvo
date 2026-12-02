<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Automation extends Model
{
    use BelongsToCompany;

    public const KINDS = [
        'WELCOME' => 'Powitanie nowego członka programu',
        'BIRTHDAY' => 'Urodziny klienta',
        'REACTIVATION' => 'Reaktywacja nieaktywnych gości',
    ];

    protected $attributes = ['active' => false, 'channel' => 'email', 'cooldown_days' => 90, 'bonus_points' => 0];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function reward(): BelongsTo
    {
        return $this->belongsTo(Reward::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(VoucherTemplate::class, 'voucher_template_id');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(AutomationRun::class);
    }

    public static function defaults(string $kind): array
    {
        return match ($kind) {
            'WELCOME' => ['subject' => 'Witamy w programie {firma}!', 'body' => "Cześć {imie}!\n\nDziękujemy za dołączenie do programu {firma}. Zbieraj punkty przy każdej wizycie.", 'cooldown_days' => 3650],
            'BIRTHDAY' => ['subject' => 'Wszystkiego najlepszego od {firma}!', 'body' => "{imie}, sto lat!\n\nMamy dla Ciebie prezent: {prezent}. Czekamy na Ciebie!", 'cooldown_days' => 300],
            default => ['subject' => 'Tęsknimy, {imie}!', 'body' => "Dawno Cię u nas nie było.\n\nWpadnij do {firma} — czeka na Ciebie: {prezent}.", 'inactive_days' => 60, 'cooldown_days' => 90],
        };
    }
}
