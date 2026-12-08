<?php

namespace App\Services;

use App\Services\Simrs\SimrsCache;

class DashboardCacheService
{
    private const PREFIX = 'dash:v1';

    public function __construct(private SimrsCache $cache) {}

    /**
     * Simpan & ambil payload dashboard terkompilasi dengan namespace domain + revisi versi
     * agar pembatalan cache (invalidation) berjalan O(1) tanpa scan key Redis.
     *
     * @return array<string, mixed>
     */
    public function remember(string $domain, string $key, callable $resolver, ?int $ttl = null): array
    {
        $version = $this->version($domain);
        $fullKey = self::PREFIX.":{$domain}:v{$version}:{$key}";
        $resolvedTtl = $ttl ?? (int) config('simrs.local_cache_ttl', 1800);

        return $this->cache->remember($fullKey, $resolvedTtl, $resolver);
    }

    /**
     * Stale-While-Revalidate untuk dashboard berbasis SIMRS agar pemuatan selalu instan.
     *
     * @return array{0: array<string, mixed>, 1: bool, 2: bool}
     */
    public function rememberSwr(string $domain, string $key, int $freshTtl, int $staleTtl, callable $resolver): array
    {
        $version = $this->version($domain);
        $fullKey = self::PREFIX.":{$domain}:v{$version}:{$key}";

        return $this->cache->rememberStaleWhileRevalidate($fullKey, $freshTtl, $staleTtl, $resolver);
    }

    /**
     * Hapus satu key spesifik pada domain saat user menekan tombol Perbarui (`?refresh=1`).
     */
    public function forget(string $domain, string $key): void
    {
        $version = $this->version($domain);
        $this->cache->forget(self::PREFIX.":{$domain}:v{$version}:{$key}");
    }

    /**
     * Invalidasi O(1) seluruh cache pada satu domain (mis. `quality` atau `innovation`)
     * saat data baru dibuat, diubah, atau dihapus.
     */
    public function invalidate(string $domain): int
    {
        $next = $this->version($domain) + 1;
        $this->cache->putScalarForever($this->versionKey($domain), $next);

        return $next;
    }

    public function version(string $domain): int
    {
        $value = $this->cache->getScalar($this->versionKey($domain), 1);

        return max(1, (int) $value);
    }

    private function versionKey(string $domain): string
    {
        return self::PREFIX.":rev:{$domain}";
    }
}
