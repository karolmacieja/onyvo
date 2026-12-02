<?php

namespace App\Services\Loyalty;

use App\Exceptions\DomainException;
use App\Support\Codes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Short-lived signed QR token (60 s, single use) for spending: reward pick-up and points redemption.
 * A screenshot is useless after a minute and can't be replayed. Format: OVYLY:T:<payload>.<sig>
 * payload = userId-companyId-target-expiresAt-jti, target = R<rewardId> | U<userRewardId> | P (identify only)
 */
final class DynamicToken
{
    public static function issue(int $userId, int $companyId, string $target = 'P'): array
    {
        $ttl = (int) config('ovyly.loyalty.dynamic_token_seconds', 60);
        $exp = now()->getTimestamp() + $ttl;
        $payload = implode('-', [$userId, $companyId, $target, $exp, Str::lower(Str::random(10))]);
        $sig = substr(Codes::hmac('dyn:'.$payload), 0, 20);

        return ['token' => 'OVYLY:T:'.$payload.'.'.$sig, 'expires_at' => $exp, 'ttl' => $ttl];
    }

    public static function looksLikeToken(string $value): bool
    {
        $v = strtoupper(trim($value));

        return str_starts_with($v, 'OVYLY:T:') || str_starts_with($v, 'ORYVO:T:'); // legacy prefix accepted
    }

    /** @return array{user_id:int, company_id:int, target:string, jti:string} */
    public static function consume(string $token, int $companyId): array
    {
        $raw = substr(trim($token), 8);
        [$payload, $sig] = array_pad(explode('.', $raw, 2), 2, '');
        if (! hash_equals(substr(Codes::hmac('dyn:'.$payload), 0, 20), $sig)) {
            throw DomainException::make('token.invalid', 'Nieprawidłowy kod QR. Poproś gościa o odświeżenie kodu w aplikacji.');
        }
        [$userId, $cid, $target, $exp, $jti] = array_pad(explode('-', $payload), 5, null);
        if ((int) $cid !== $companyId) {
            throw DomainException::make('token.other_company', 'Kod pochodzi z programu innej sieci.');
        }
        if ((int) $exp < now()->getTimestamp()) {
            throw DomainException::make('token.expired', 'Kod QR wygasł (ważny 60 s). Poproś gościa o odświeżenie.');
        }
        $inserted = DB::table('used_tokens')->insertOrIgnore(['jti' => $jti, 'expires_at' => date('Y-m-d H:i:s', (int) $exp + 60)]);
        if ($inserted === 0) {
            throw DomainException::make('token.used', 'Ten kod został już użyty.');
        }

        return ['user_id' => (int) $userId, 'company_id' => (int) $cid, 'target' => (string) $target, 'jti' => (string) $jti];
    }

    public static function purgeExpired(): int
    {
        return DB::table('used_tokens')->where('expires_at', '<', now())->delete();
    }
}
