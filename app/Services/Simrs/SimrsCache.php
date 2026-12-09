<?php

namespace App\Services\Simrs;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

class SimrsCache
{
    private const COOLDOWN_CACHE_KEY = 'simrs:primary_cache:cooldown_until';

    private static int $primaryUnavailableUntil = 0;

    public function remember(string $key, int $ttl, callable $resolver): array
    {
        [$value] = $this->rememberWithHit($key, $ttl, $resolver);

        return $value;
    }

    /**
     * Stale-While-Revalidate (SWR): menyajikan cache dalam <1ms bahkan saat soft-TTL habis
     * (selama masih dalam jendela staleTtl), lalu menyegarkan cache secara senyap setelah
     * response dikirim ke browser (`app()->terminating`).
     *
     * @return array{0: array<string, mixed>, 1: bool, 2: bool} [value, hit, stale]
     */
    public function rememberStaleWhileRevalidate(string $key, int $freshTtl, int $staleTtl, callable $resolver): array
    {
        $effectiveStaleTtl = max($freshTtl, $staleTtl);
        [$cache, $fallback] = $this->repository();

        try {
            $raw = $cache->get($key);
        } catch (\Throwable $exception) {
            if (! $fallback) {
                $this->markPrimaryUnavailable();
                [$cache] = $this->fallbackRepository();
                $raw = $cache->get($key);
            } else {
                throw $exception;
            }
        }

        $decoded = $this->decodeWithMeta($raw);
        if ($decoded !== null) {
            [$value, $freshUntil] = $decoded;
            $isStale = $freshUntil !== null && time() > $freshUntil;

            if ($isStale && ! app()->runningInConsole() && ! app()->runningUnitTests()) {
                $this->scheduleBackgroundRefresh($key, $freshTtl, $effectiveStaleTtl, $resolver);
            }

            return [$value, true, $isStale];
        }

        [$value, $hit] = $this->rememberWithHitAndFreshness($key, $freshTtl, $effectiveStaleTtl, $resolver);

        return [$value, $hit, false];
    }

    public function rememberWithHit(string $key, int $ttl, callable $resolver): array
    {
        [$cache, $fallback] = $this->repository();
        try {
            $cached = $this->decode($cache->get($key));
        } catch (\Throwable $exception) {
            if (! $fallback) {
                $this->markPrimaryUnavailable();
                [$cache] = $this->fallbackRepository();
                $cached = $this->decode($cache->get($key));
            } else {
                throw $exception;
            }
        }
        if (is_array($cached)) {
            return [$cached, true];
        }

        $lock = $cache->lock($key.':lock', (int) config('simrs.cache_lock_seconds', 120));
        $resolved = false;
        $resolvedValue = null;
        $resolverException = null;
        try {
            return $lock->block((int) config('simrs.cache_lock_wait', 15), function () use ($cache, $key, $ttl, $resolver, &$resolved, &$resolvedValue, &$resolverException): array {
                $cached = $this->decode($cache->get($key));
                if (is_array($cached)) {
                    return [$cached, true];
                }
                try {
                    $resolvedValue = $resolver();
                } catch (\Throwable $exception) {
                    $resolverException = $exception;
                    throw $exception;
                }
                $resolved = true;
                $cache->put($key, $this->encode($resolvedValue), $ttl);

                return [$resolvedValue, false];
            });
        } catch (\Throwable $exception) {
            if ($resolverException) {
                throw $resolverException;
            }
            if ($resolved) {
                if (! $fallback) {
                    $this->markPrimaryUnavailable();
                    [$fallbackCache] = $this->fallbackRepository();
                    try {
                        $fallbackCache->put($key, $this->encode($resolvedValue), $ttl);
                    } catch (\Throwable) {
                    }
                }

                return [$resolvedValue, false];
            }
            if (! $fallback) {
                $this->markPrimaryUnavailable();
                [$fallbackCache] = $this->fallbackRepository();

                return $this->rememberOn($fallbackCache, $key, $ttl, $resolver);
            }
            throw $exception;
        }
    }

    public function has(string $key): bool
    {
        [$cache] = $this->repository();
        try {
            return $cache->has($key);
        } catch (\Throwable) {
            $this->markPrimaryUnavailable();
            [$fallback] = $this->fallbackRepository();

            return $fallback->has($key);
        }
    }

    public function forget(string $key): void
    {
        foreach (array_unique([config('simrs.cache_store'), config('simrs.cache_fallback_store')]) as $store) {
            if (! $store || ($store === 'redis' && $this->isPrimaryOnCooldown())) {
                continue;
            }
            try {
                Cache::store($store)->forget($key);
            } catch (\Throwable) {
                if ($store === 'redis') {
                    $this->markPrimaryUnavailable();
                }
            }
        }
    }

    public function getScalar(string $key, mixed $default = null): mixed
    {
        [$cache, $fallback] = $this->repository();
        try {
            return $cache->get($key, $default);
        } catch (\Throwable) {
            if (! $fallback) {
                $this->markPrimaryUnavailable();

                return $this->fallbackRepository()[0]->get($key, $default);
            }

            return $default;
        }
    }

    public function putScalarForever(string $key, mixed $value): void
    {
        foreach (array_unique([config('simrs.cache_store'), config('simrs.cache_fallback_store')]) as $store) {
            if (! $store || ($store === 'redis' && $this->isPrimaryOnCooldown())) {
                continue;
            }
            try {
                Cache::store($store)->forever($key, $value);
            } catch (\Throwable) {
                if ($store === 'redis') {
                    $this->markPrimaryUnavailable();
                }
            }
        }
    }

    private function rememberOn(Repository $cache, string $key, int $ttl, callable $resolver): array
    {
        $cached = $this->decode($cache->get($key));
        if (is_array($cached)) {
            return [$cached, true];
        }
        $lock = $cache->lock($key.':lock', (int) config('simrs.cache_lock_seconds', 120));

        return $lock->block((int) config('simrs.cache_lock_wait', 15), function () use ($cache, $key, $ttl, $resolver): array {
            $cached = $this->decode($cache->get($key));
            if (is_array($cached)) {
                return [$cached, true];
            }
            $value = $resolver();
            $cache->put($key, $this->encode($value), $ttl);

            return [$value, false];
        });
    }

    public function activeStoreName(): string
    {
        $store = (string) config('simrs.cache_store', 'file');
        if ($store === 'redis' && $this->isPrimaryOnCooldown()) {
            return (string) config('simrs.cache_fallback_store', 'file');
        }

        return $store;
    }

    private function repository(): array
    {
        $store = (string) config('simrs.cache_store', 'file');
        if ($store === 'redis' && $this->isPrimaryOnCooldown()) {
            return $this->fallbackRepository();
        }

        return [Cache::store($store), false];
    }

    private function isPrimaryOnCooldown(): bool
    {
        $now = time();
        if (self::$primaryUnavailableUntil > $now) {
            return true;
        }
        try {
            $until = (int) Cache::store(config('simrs.cache_fallback_store', 'file'))->get(self::COOLDOWN_CACHE_KEY, 0);
            if ($until > $now) {
                self::$primaryUnavailableUntil = $until;

                return true;
            }
        } catch (\Throwable) {
        }

        return false;
    }

    private function markPrimaryUnavailable(): void
    {
        $cooldown = max(10, (int) config('simrs.cache_failure_cooldown', 60));
        $until = time() + $cooldown;
        self::$primaryUnavailableUntil = $until;
        try {
            Cache::store(config('simrs.cache_fallback_store', 'file'))->put(self::COOLDOWN_CACHE_KEY, $until, $cooldown);
        } catch (\Throwable) {
        }
    }

    private function fallbackRepository(): array
    {
        return [Cache::store(config('simrs.cache_fallback_store', 'file')), true];
    }

    private function encode(array $value, ?int $freshUntil = null): array
    {
        $serialized = serialize($value);
        $meta = $freshUntil !== null ? ['fresh_until' => $freshUntil] : [];
        if (strlen($serialized) < (int) config('simrs.cache_compress_threshold', 65536) || ! function_exists('gzcompress')) {
            return ['format' => 'plain', 'value' => $value, ...$meta];
        }

        return ['format' => 'gzip', 'value' => gzcompress($serialized, 6), ...$meta];
    }

    private function decode(mixed $payload): ?array
    {
        $decoded = $this->decodeWithMeta($payload);

        return $decoded !== null ? $decoded[0] : null;
    }

    /**
     * @return array{0: array<string, mixed>, 1: ?int}|null
     */
    private function decodeWithMeta(mixed $payload): ?array
    {
        if (! is_array($payload) || ! isset($payload['format'])) {
            return is_array($payload) ? [$payload, null] : null;
        }
        $freshUntil = isset($payload['fresh_until']) ? (int) $payload['fresh_until'] : null;
        if ($payload['format'] === 'plain') {
            return is_array($payload['value'] ?? null) ? [$payload['value'], $freshUntil] : null;
        }
        if ($payload['format'] !== 'gzip' || ! is_string($payload['value'] ?? null)) {
            return null;
        }
        $decoded = gzuncompress($payload['value']);

        return $decoded === false ? null : [unserialize($decoded, ['allowed_classes' => true]), $freshUntil];
    }

    private function rememberWithHitAndFreshness(string $key, int $freshTtl, int $staleTtl, callable $resolver): array
    {
        $freshUntil = time() + $freshTtl;
        [$cache, $fallback] = $this->repository();

        $lock = $cache->lock($key.':lock', (int) config('simrs.cache_lock_seconds', 120));
        $resolved = false;
        $resolvedValue = null;
        $resolverException = null;

        try {
            return $lock->block((int) config('simrs.cache_lock_wait', 15), function () use ($cache, $key, $staleTtl, $freshUntil, $resolver, &$resolved, &$resolvedValue, &$resolverException): array {
                $cached = $this->decode($cache->get($key));
                if (is_array($cached)) {
                    return [$cached, true];
                }
                try {
                    $resolvedValue = $resolver();
                } catch (\Throwable $exception) {
                    $resolverException = $exception;
                    throw $exception;
                }
                $resolved = true;
                $cache->put($key, $this->encode($resolvedValue, $freshUntil), $staleTtl);

                return [$resolvedValue, false];
            });
        } catch (\Throwable $exception) {
            if ($resolverException) {
                throw $resolverException;
            }
            if ($resolved) {
                if (! $fallback) {
                    $this->markPrimaryUnavailable();
                    [$fallbackCache] = $this->fallbackRepository();
                    try {
                        $fallbackCache->put($key, $this->encode($resolvedValue, $freshUntil), $staleTtl);
                    } catch (\Throwable) {
                    }
                }

                return [$resolvedValue, false];
            }
            if (! $fallback) {
                $this->markPrimaryUnavailable();
                [$fallbackCache] = $this->fallbackRepository();

                return $this->rememberOn($fallbackCache, $key, $staleTtl, $resolver);
            }
            throw $exception;
        }
    }

    private function scheduleBackgroundRefresh(string $key, int $freshTtl, int $staleTtl, callable $resolver): void
    {
        app()->terminating(function () use ($key, $freshTtl, $staleTtl, $resolver): void {
            try {
                [$cache] = $this->repository();
                $lock = $cache->lock($key.':swr', (int) config('simrs.cache_lock_seconds', 120));
                if (! $lock->get()) {
                    return;
                }
                try {
                    $value = $resolver();
                    $cache->put($key, $this->encode($value, time() + $freshTtl), $staleTtl);
                } finally {
                    $lock->release();
                }
            } catch (\Throwable) {
            }
        });
    }
}
