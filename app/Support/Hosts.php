<?php

namespace App\Support;

/** Host names of the platform and absolute URL helpers (links between hosts must be absolute). */
final class Hosts
{
    public static function root(): string
    {
        return (string) config('oryvo.root_domain');
    }

    public static function panel(): string
    {
        return 'panel.'.self::root();
    }

    public static function scanner(): string
    {
        return 'skaner.'.self::root();
    }

    public static function api(): string
    {
        return 'api.'.self::root();
    }

    public static function tenant(string $slug): string
    {
        return $slug.'.'.self::root();
    }

    public static function url(string $host, string $path = '/'): string
    {
        $port = config('oryvo.url_port');
        $scheme = config('oryvo.url_scheme', 'https');

        return $scheme.'://'.$host.($port ? ':'.$port : '').'/'.ltrim($path, '/');
    }

    /** Subdomain label for {label}.{root}, or null when the host is not a direct subdomain. */
    public static function subdomainLabel(string $host): ?string
    {
        $host = strtolower($host);
        $suffix = '.'.self::root();
        if (! str_ends_with($host, $suffix)) {
            return null;
        }
        $label = substr($host, 0, -strlen($suffix));

        return preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/', $label) ? $label : null;
    }
}
