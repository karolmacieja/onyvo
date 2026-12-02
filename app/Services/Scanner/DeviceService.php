<?php

namespace App\Services\Scanner;

use App\Exceptions\DomainException;
use App\Models\Device;
use App\Models\Location;
use App\Models\LocationStaff;
use App\Models\StaffMember;
use App\Services\Audit;
use App\Services\OperationContext;
use App\Support\Codes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Device pairing (one-time code / QR -> long-lived device token bound to a location, revocable from the panel)
 * and staff PINs (unique per location only; stored as a keyed hash of location + PIN).
 */
final class DeviceService
{
    /** @return array{device: Device, code: string} the plain pairing code is shown once in the panel */
    public function createPairing(OperationContext $ctx, Location $location, string $name): array
    {
        if ($location->company_id !== $ctx->company->id || $location->is_virtual) {
            throw DomainException::make('location.invalid', 'Urządzenie można sparować tylko z lokalem fizycznym.');
        }
        $code = $this->uniquePairingCode();
        $device = Device::create([
            'company_id' => $ctx->company->id,
            'location_id' => $location->id,
            'name' => $name,
            'pairing_code_hash' => Codes::hmac('pair:'.$code),
            'pairing_expires_at' => now()->addMinutes((int) config('oryvo.scanner.pairing_minutes', 15)),
        ]);
        Audit::log($ctx, 'device.pairing_created', $device);

        return ['device' => $device, 'code' => $code];
    }

    /** Exchange a pairing code for a device token (returned once). */
    public function pair(string $code, ?string $userAgent = null): array
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
        $device = Device::where('pairing_code_hash', Codes::hmac('pair:'.$code))->first();
        if (! $device || ! $device->pairing_expires_at || $device->pairing_expires_at->isPast() || $device->revoked_at) {
            throw DomainException::make('pairing.invalid', 'Kod parowania jest nieprawidłowy lub wygasł.', 404);
        }
        $token = Codes::token(48);
        $device->forceFill([
            'token_hash' => Codes::hmac('device:'.$token),
            'pairing_code_hash' => null,
            'pairing_expires_at' => null,
            'paired_at' => now(),
            'user_agent' => $userAgent ? mb_substr($userAgent, 0, 250) : null,
        ])->save();
        Audit::log(new OperationContext($device->company, $device->location, $device), 'device.paired', $device);

        return ['device' => $device, 'token' => $token];
    }

    public function resolveToken(?string $token): ?Device
    {
        if (! $token) {
            return null;
        }
        $device = Device::where('token_hash', Codes::hmac('device:'.$token))->with('location.company', 'location.legalEntity')->first();
        if (! $device || ! $device->isActive() || ! $device->location?->active) {
            return null;
        }
        if (! $device->last_seen_at || $device->last_seen_at->lt(now()->subMinute())) {
            $device->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        return $device;
    }

    public function revoke(OperationContext $ctx, Device $device): void
    {
        if ($device->company_id !== $ctx->company->id) {
            abort(404);
        }
        $device->forceFill(['revoked_at' => now(), 'token_hash' => null, 'pairing_code_hash' => null])->save();
        Audit::log($ctx, 'device.revoked', $device);
    }

    /** Assign a staff member to a location with a role and PIN (4 or 6 digits). */
    public function setStaffPin(OperationContext $ctx, StaffMember $staff, Location $location, string $role, string $pin): LocationStaff
    {
        if ($staff->company_id !== $ctx->company->id || $location->company_id !== $ctx->company->id) {
            abort(404);
        }
        if (! preg_match('/^(\d{4}|\d{6})$/', $pin)) {
            throw DomainException::make('pin.format', 'PIN musi mieć 4 lub 6 cyfr.');
        }
        if (preg_match('/^(\d)\1+$/', $pin) || str_contains('0123456789', $pin) || str_contains('9876543210', $pin)) {
            throw DomainException::make('pin.weak', 'PIN jest zbyt prosty (np. 1111, 1234).');
        }
        if (! in_array($role, [LocationStaff::WAITER, LocationStaff::MANAGER], true)) {
            throw DomainException::make('role.invalid', 'Nieznana rola.');
        }
        $hash = self::pinHash($location->id, $pin);
        $taken = LocationStaff::where('location_id', $location->id)->where('pin_hash', $hash)->where('staff_member_id', '!=', $staff->id)->exists();
        if ($taken) {
            throw DomainException::make('pin.taken', 'Ten PIN jest już używany w tym lokalu.');
        }

        return DB::transaction(function () use ($ctx, $staff, $location, $role, $hash) {
            $ls = LocationStaff::updateOrCreate(
                ['location_id' => $location->id, 'staff_member_id' => $staff->id],
                ['role' => $role, 'pin_hash' => $hash, 'active' => true],
            );
            Audit::log($ctx, 'staff.pin_set', $ls, data: ['location_id' => $location->id, 'role' => $role]);

            return $ls;
        });
    }

    /** PIN login on a device, rate limited per device. */
    public function authenticatePin(Device $device, string $pin): LocationStaff
    {
        $key = 'pin-attempts:'.$device->id;
        $attempts = (int) Cache::get($key, 0);
        if ($attempts >= (int) config('oryvo.scanner.pin_attempts', 5)) {
            throw DomainException::make('pin.locked', 'Zbyt wiele błędnych prób. Spróbuj ponownie za 5 minut.', 429);
        }
        $ls = LocationStaff::where('location_id', $device->location_id)
            ->where('pin_hash', self::pinHash($device->location_id, $pin))
            ->where('active', true)
            ->with('staffMember')
            ->first();
        if (! $ls || ! $ls->staffMember?->active) {
            Cache::put($key, $attempts + 1, now()->addMinutes(5));
            throw DomainException::make('pin.invalid', 'Nieprawidłowy PIN.', 401);
        }
        Cache::forget($key);

        return $ls;
    }

    /** Manager PIN escalation for an operation (void after 15 min, receipt correction, promo). */
    public function authorizeManager(Device $device, ?string $pin): LocationStaff
    {
        if (! $pin) {
            throw DomainException::make('auth.manager_required', 'Wymagany PIN managera.', 403);
        }
        $ls = $this->authenticatePin($device, $pin);
        if (! $ls->isManager()) {
            throw DomainException::make('auth.manager_required', 'Ten PIN nie należy do managera lokalu.', 403);
        }

        return $ls;
    }

    public static function pinHash(int $locationId, string $pin): string
    {
        return Codes::hmac('pin:'.$locationId.':'.$pin);
    }

    private function uniquePairingCode(): string
    {
        do {
            $code = substr(str_shuffle(str_repeat('ABCDEFGHJKMNPQRSTUVWXYZ23456789', 3)), 0, 8);
        } while (Device::where('pairing_code_hash', Codes::hmac('pair:'.$code))->exists());

        return $code;
    }
}
