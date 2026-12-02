<?php

namespace App\Services\Tenancy;

use App\Exceptions\DomainException;
use App\Models\Addon;
use App\Models\Company;
use App\Models\Domain;
use App\Models\IntegrationLog;
use App\Support\Hosts;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Custom client domains (paid add-on): the client points a CNAME (klub.nazwasieci.pl -> operator host); we verify
 * DNS and, if configured, register a DirectAdmin Domain Pointer (Let's Encrypt is then issued by DirectAdmin).
 * Tenant resolution itself needs no change: the Host header is matched against ACTIVE domains.
 */
final class DomainService
{
    public function add(Company $company, string $hostname): Domain
    {
        if (! $company->addons()->where('slug', Addon::CUSTOM_DOMAIN)->exists()) {
            throw DomainException::make('domain.addon', 'Własna domena to płatny dodatek — poproś operatora o jego aktywację.', 403);
        }
        $host = strtolower(trim($hostname));
        $host = preg_replace('#^https?://#', '', $host);
        $host = rtrim(explode('/', $host)[0], '.');
        if (! preg_match('/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host) || str_ends_with($host, '.'.Hosts::root()) || $host === Hosts::root()) {
            throw DomainException::make('domain.invalid', 'Podaj poprawną domenę, np. klub.nazwasieci.pl.');
        }
        if (Domain::where('hostname', $host)->exists()) {
            throw DomainException::make('domain.taken', 'Ta domena jest już podłączona.');
        }

        return Domain::create(['company_id' => $company->id, 'hostname' => $host, 'verification_token' => Str::random(32)]);
    }

    public function verify(Domain $domain): Domain
    {
        $target = (string) config('oryvo.cname_target');
        $records = @dns_get_record($domain->hostname, DNS_CNAME) ?: [];
        $ok = collect($records)->contains(fn ($r) => rtrim(strtolower($r['target'] ?? ''), '.') === strtolower($target));
        if (! $ok && app()->environment('local', 'testing') && str_ends_with($domain->hostname, '.localhost')) {
            $ok = true;
        }
        if (! $ok) {
            $domain->update(['status' => 'PENDING', 'last_error' => "Brak rekordu CNAME {$domain->hostname} → {$target}"]);

            return $domain;
        }
        $error = $this->directAdminPointer($domain);
        $domain->update(['status' => $error ? 'ERROR' : 'ACTIVE', 'verified_at' => $error ? null : now(), 'last_error' => $error]);
        Cache::forget('tenant-host:'.$domain->hostname);

        return $domain;
    }

    public function remove(Domain $domain): void
    {
        Cache::forget('tenant-host:'.$domain->hostname);
        $domain->delete();
    }

    /** DirectAdmin CMD_API_DOMAIN_POINTER (optional; manual configuration otherwise). Returns an error or null. */
    private function directAdminPointer(Domain $domain): ?string
    {
        $cfg = config('oryvo.directadmin');
        if (empty($cfg['url']) || empty($cfg['login_key'])) {
            return null;
        }
        $res = Http::withBasicAuth($cfg['user'], $cfg['login_key'])->asForm()->timeout(20)
            ->post(rtrim($cfg['url'], '/').'/CMD_API_DOMAIN_POINTER', ['domain' => $cfg['domain'], 'action' => 'add', 'from' => $domain->hostname, 'alias' => 'yes']);
        IntegrationLog::create(['company_id' => $domain->company_id, 'integration' => 'directadmin', 'direction' => 'out', 'event' => 'domain_pointer.add',
            'success' => $res->successful() && ! str_contains($res->body(), 'error=1'), 'http_status' => $res->status()]);

        return $res->successful() && ! str_contains($res->body(), 'error=1') ? null : 'DirectAdmin: '.mb_substr($res->body(), 0, 200);
    }
}
