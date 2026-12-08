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
            if (! $store) {
                continue;
            }
            try {
                Cache::store($store)->forget($key);
            } catch (\Throwable) {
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

    private function encode(array $value): array
    {
        $serialized = serialize($value);
        if (strlen($serialized) < (int) config('simrs.cache_compress_threshold', 65536) || ! function_exists('gzcompress')) {
            return ['format' => 'plain', 'value' => $value];
        }

        return ['format' => 'gzip', 'value' => gzcompress($serialized, 6)];
    }

    private function decode(mixed $payload): ?array
    {
        if (! is_array($payload) || ! isset($payload['format'])) {
            return is_array($payload) ? $payload : null;
        }
        if ($payload['format'] === 'plain') {
            return is_array($payload['value'] ?? null) ? $payload['value'] : null;
        }
        if ($payload['format'] !== 'gzip' || ! is_string($payload['value'] ?? null)) {
            return null;
        }
        $decoded = gzuncompress($payload['value']);

        return $decoded === false ? null : unserialize($decoded, ['allowed_classes' => true]);
    }
}
