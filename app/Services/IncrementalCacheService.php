<?php

namespace App\Services;

use App\Services\Simrs\ReadOnlySimrs;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use InvalidArgumentException;

class IncrementalCacheService
{
    private const KEY_PREFIX = 'simrs:inc:v1';

    private const COOLDOWN_CACHE_KEY = 'simrs:primary_cache:cooldown_until';

    private static int $redisUnavailableUntil = 0;

    public function __construct(private ReadOnlySimrs $simrs) {}

    /**
     * Daftar seluruh dataset yang terdaftar untuk Incremental Delta Sync.
     *
     * @return array<string, array<string, mixed>>
     */
    public function datasets(): array
    {
        return config('incremental_cache.datasets', []);
    }

    /**
     * Fast Data Retrieval: selalu membaca data dari Redis Hash (sub-millisecond).
     * Jika cache kosong / ter-flush (Cold Cache), otomatis menjalankan Initial Load
     * secara aman dengan Atomic Lock.
     *
     * @param  array<string, mixed>  $filters  Opsional: ['from' => 'YYYY-MM-DD', 'to' => 'YYYY-MM-DD', 'date_field' => 'tgl_registrasi', 'limit' => int]
     * @return array{dataset: string, source: string, count: int, meta: array<string, mixed>, data: array<int, array<string, mixed>>}
     */
    public function getAllData(string $dataset = 'reg_periksa', array $filters = []): array
    {
        $definition = $this->definition($dataset);
        $meta = $this->readMeta($dataset);
        $rows = $this->readHash($dataset);
        $source = 'redis_hit';

        if (! ($meta['initialized'] ?? false) || ($rows === [] && ($meta['rows_count'] ?? 0) > 0)) {
            $syncResult = $this->syncDeltaData($dataset);
            $rows = $this->readHash($dataset);
            $meta = $this->readMeta($dataset);
            $source = $syncResult['mode'] ?? 'initial_load';
        }

        $filtered = $this->applyFilters($rows, $filters);

        return [
            'dataset' => $dataset,
            'label' => $definition['label'] ?? $dataset,
            'source' => $source,
            'count' => count($filtered),
            'total_cached' => count($rows),
            'meta' => $meta,
            'data' => $filtered,
        ];
    }

    /**
     * Incremental Delta Sync (dijalankan oleh scheduler setiap 10 menit atau on-demand).
     * - Cold Cache: menarik data awal terbatasi jendela initial_days lalu menyimpan ke Redis Hash via Pipeline.
     * - Warm Cache: HANYA men-query data baru/berubah menggunakan watermark (`WHERE watermark > last_watermark`),
     *   lalu merge (HSET) via Redis Pipeline tanpa menghapus data historis di Redis.
     * - Dilindungi Redis Atomic Lock (`Cache::lock()`) agar tidak terjadi tumpang tindih.
     *
     * @return array<string, mixed>
     */
    public function syncDeltaData(?string $dataset = null): array
    {
        if ($dataset === null) {
            $results = [];
            foreach (array_keys($this->datasets()) as $name) {
                $results[$name] = $this->syncDeltaData($name);
            }

            return $results;
        }

        $definition = $this->definition($dataset);
        $lockKey = $this->lockKey($dataset);
        $lockSeconds = (int) config('simrs.incremental_lock_seconds', 540);
        $lock = $this->lockStore()->lock($lockKey, $lockSeconds);

        if (! $lock->get()) {
            Log::info('IncrementalCacheService: sinkronisasi dilewati karena lock masih aktif.', [
                'dataset' => $dataset,
                'lock_key' => $lockKey,
            ]);

            return [
                'dataset' => $dataset,
                'status' => 'skipped_locked',
                'mode' => 'locked',
                'synced_rows' => 0,
                'total_rows' => (int) ($this->readMeta($dataset)['rows_count'] ?? 0),
                'watermark' => $this->readMeta($dataset)['last_watermark'] ?? null,
            ];
        }

        try {
            $startedAt = microtime(true);
            $meta = $this->readMeta($dataset);
            $isInitialized = (bool) ($meta['initialized'] ?? false);
            $lastWatermark = $meta['last_watermark'] ?? null;

            if (! $isInitialized || $lastWatermark === null || $lastWatermark === '') {
                $mode = 'initial_load';
                $initialFrom = CarbonImmutable::today(config('app.timezone'))
                    ->subDays(max(1, (int) config('simrs.incremental_initial_days', 90)))
                    ->toDateString();
                $repeats = (int) ($definition['initial_binding_repeats'] ?? 1);
                $bindings = array_fill(0, $repeats, $initialFrom);
                $rows = $this->simrs->select($definition['initial_sql'], $bindings);
            } else {
                $mode = 'delta_sync';
                $repeats = (int) ($definition['delta_binding_repeats'] ?? 1);
                $bindings = array_fill(0, $repeats, (string) $lastWatermark);
                $rows = $this->simrs->select($definition['delta_sql'], $bindings);
            }

            [$mergedCount, $newWatermark] = $this->mergeIntoHash(
                $dataset,
                $rows,
                (string) $definition['primary_key'],
                (string) $definition['watermark_column'],
                $lastWatermark
            );

            $totalRows = $this->hashLength($dataset);
            $finalWatermark = $newWatermark ?? $lastWatermark ?? CarbonImmutable::now(config('app.timezone'))->format(
                ($definition['date_watermark'] ?? false) ? 'Y-m-d' : 'Y-m-d H:i:s'
            );

            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
            $nextMeta = [
                'initialized' => true,
                'dataset' => $dataset,
                'label' => $definition['label'] ?? $dataset,
                'last_watermark' => (string) $finalWatermark,
                'last_synced_at' => CarbonImmutable::now(config('app.timezone'))->toIso8601String(),
                'last_sync_mode' => $mode,
                'last_delta_count' => $mergedCount,
                'rows_count' => $totalRows,
                'duration_ms' => $durationMs,
                'storage' => $this->usingNativeRedis() ? 'redis_hash' : 'cache_fallback',
                'affected_modules' => $definition['affected_modules'] ?? [],
            ];
            $this->writeMeta($dataset, $nextMeta);

            if ($mergedCount > 0) {
                $this->bumpDatasetRevision($dataset);
            }

            Log::info('IncrementalCacheService: sinkronisasi dataset selesai.', [
                'dataset' => $dataset,
                'mode' => $mode,
                'synced_rows' => $mergedCount,
                'total_rows' => $totalRows,
                'previous_watermark' => $lastWatermark,
                'watermark' => $finalWatermark,
                'duration_ms' => $durationMs,
                'storage' => $nextMeta['storage'],
            ]);

            return [
                'dataset' => $dataset,
                'status' => 'synced',
                'mode' => $mode,
                'synced_rows' => $mergedCount,
                'total_rows' => $totalRows,
                'previous_watermark' => $lastWatermark,
                'watermark' => $finalWatermark,
                'duration_ms' => $durationMs,
                'affected_modules' => $definition['affected_modules'] ?? [],
            ];
        } catch (\Throwable $exception) {
            Log::error('IncrementalCacheService: sinkronisasi dataset gagal.', [
                'dataset' => $dataset,
                'error' => $exception->getMessage(),
            ]);
            throw $exception;
        } finally {
            optional($lock)->release();
        }
    }

    /**
     * Reset penuh cache untuk satu atau semua dataset, lalu lakukan Initial Load ulang.
     * Berguna untuk admin ketika terjadi koreksi massal data historis di SIMRS.
     *
     * @return array<string, mixed>
     */
    public function forceRefresh(?string $dataset = null): array
    {
        if ($dataset === null) {
            $results = [];
            foreach (array_keys($this->datasets()) as $name) {
                $results[$name] = $this->forceRefresh($name);
            }

            return $results;
        }

        $this->definition($dataset);
        $this->clearDataset($dataset);
        $this->bumpDatasetRevision($dataset);

        Log::info('IncrementalCacheService: forceRefresh menghapus cache dan memuat ulang data awal.', [
            'dataset' => $dataset,
        ]);

        return $this->syncDeltaData($dataset);
    }

    /**
     * Informasi status watermark dan jumlah baris di Redis untuk monitoring.
     *
     * @return array<string, mixed>
     */
    public function status(?string $dataset = null): array
    {
        if ($dataset !== null) {
            $definition = $this->definition($dataset);
            $meta = $this->readMeta($dataset);

            return [
                'dataset' => $dataset,
                'label' => $definition['label'] ?? $dataset,
                'initialized' => (bool) ($meta['initialized'] ?? false),
                'rows_count' => (int) ($meta['rows_count'] ?? 0),
                'last_watermark' => $meta['last_watermark'] ?? null,
                'last_synced_at' => $meta['last_synced_at'] ?? null,
                'last_sync_mode' => $meta['last_sync_mode'] ?? null,
                'last_delta_count' => (int) ($meta['last_delta_count'] ?? 0),
                'duration_ms' => (int) ($meta['duration_ms'] ?? 0),
                'storage' => $meta['storage'] ?? ($this->usingNativeRedis() ? 'redis_hash' : 'cache_fallback'),
                'revision' => $this->datasetRevision($dataset),
            ];
        }

        $summary = [];
        foreach (array_keys($this->datasets()) as $name) {
            $summary[$name] = $this->status($name);
        }

        return $summary;
    }

    /**
     * Nomor revisi inkremental per modul untuk validasi cache berbasis delta.
     */
    public function moduleRevision(string $module): int
    {
        $revision = 0;
        foreach ($this->datasets() as $name => $definition) {
            if (in_array($module, $definition['affected_modules'] ?? [], true)) {
                $revision += $this->datasetRevision($name);
            }
        }

        return $revision;
    }

    public function datasetRevision(string $dataset): int
    {
        try {
            return (int) $this->metaStore()->get($this->revisionKey($dataset), 0);
        } catch (\Throwable) {
            return 0;
        }
    }

    private function bumpDatasetRevision(string $dataset): void
    {
        $store = $this->metaStore();
        $key = $this->revisionKey($dataset);
        try {
            $next = ((int) $store->get($key, 0)) + 1;
            $store->forever($key, $next);
        } catch (\Throwable) {
        }
    }

    /**
     * Merge baris delta ke dalam Redis Hash menggunakan Redis::pipeline() secara chunked.
     *
     * @param  Collection<int, object>  $rows
     * @return array{0: int, 1: ?string}
     */
    private function mergeIntoHash(string $dataset, Collection $rows, string $primaryKey, string $watermarkColumn, ?string $currentWatermark): array
    {
        $entries = [];
        $maxWatermark = $currentWatermark;

        foreach ($rows as $row) {
            $arrayRow = is_array($row) ? $row : (array) $row;
            $id = (string) ($arrayRow[$primaryKey] ?? '');
            if ($id === '') {
                continue;
            }
            $entries[$id] = json_encode($arrayRow, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $rowWatermark = isset($arrayRow[$watermarkColumn]) ? (string) $arrayRow[$watermarkColumn] : null;
            if ($rowWatermark !== null && $rowWatermark !== '' && ($maxWatermark === null || strcmp($rowWatermark, $maxWatermark) > 0)) {
                $maxWatermark = $rowWatermark;
            }
        }

        if ($entries === []) {
            return [0, $maxWatermark];
        }

        $chunkSize = max(50, (int) config('simrs.incremental_pipeline_chunk', 500));

        if ($this->usingNativeRedis()) {
            try {
                $connection = Redis::connection($this->redisConnectionName());
                $hashKey = $this->hashKey($dataset);
                foreach (array_chunk($entries, $chunkSize, true) as $chunk) {
                    $connection->pipeline(function ($pipe) use ($hashKey, $chunk): void {
                        foreach ($chunk as $field => $encoded) {
                            $pipe->hset($hashKey, (string) $field, $encoded);
                        }
                    });
                }

                return [count($entries), $maxWatermark];
            } catch (\Throwable $exception) {
                $this->markRedisUnavailable();
                Log::warning('IncrementalCacheService: Redis pipeline gagal, beralih ke fallback cache.', [
                    'dataset' => $dataset,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        // Fallback untuk lingkungan non-Redis (mis. array/file cache di unit test atau saat Redis down)
        $store = $this->fallbackStore();
        $existing = $store->get($this->hashKey($dataset), []);
        if (! is_array($existing)) {
            $existing = [];
        }
        $merged = array_replace($existing, $entries);
        $store->forever($this->hashKey($dataset), $merged);

        return [count($entries), $maxWatermark];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function readHash(string $dataset): array
    {
        if ($this->usingNativeRedis()) {
            try {
                $raw = Redis::connection($this->redisConnectionName())->hgetall($this->hashKey($dataset));
                if (is_array($raw)) {
                    return $this->decodeEntries($raw);
                }
            } catch (\Throwable) {
                $this->markRedisUnavailable();
            }
        }

        $raw = $this->fallbackStore()->get($this->hashKey($dataset), []);

        return is_array($raw) ? $this->decodeEntries($raw) : [];
    }

    private function hashLength(string $dataset): int
    {
        if ($this->usingNativeRedis()) {
            try {
                return (int) Redis::connection($this->redisConnectionName())->hlen($this->hashKey($dataset));
            } catch (\Throwable) {
                $this->markRedisUnavailable();
            }
        }

        $raw = $this->fallbackStore()->get($this->hashKey($dataset), []);

        return is_array($raw) ? count($raw) : 0;
    }

    private function clearDataset(string $dataset): void
    {
        if ($this->usingNativeRedis()) {
            try {
                Redis::connection($this->redisConnectionName())->del([$this->hashKey($dataset), $this->metaKey($dataset)]);
            } catch (\Throwable) {
                $this->markRedisUnavailable();
            }
        }

        foreach (array_unique([$this->cacheStoreName(), config('simrs.cache_fallback_store', 'file')]) as $storeName) {
            if (! $storeName || ($storeName === 'redis' && ! $this->usingNativeRedis())) {
                continue;
            }
            try {
                $store = Cache::store($storeName);
                $store->forget($this->hashKey($dataset));
                $store->forget($this->metaKey($dataset));
            } catch (\Throwable) {
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function readMeta(string $dataset): array
    {
        if ($this->usingNativeRedis()) {
            try {
                $raw = Redis::connection($this->redisConnectionName())->get($this->metaKey($dataset));
                if (is_string($raw) && $raw !== '') {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded)) {
                        return $decoded;
                    }
                }
            } catch (\Throwable) {
                $this->markRedisUnavailable();
            }
        }

        $cached = $this->fallbackStore()->get($this->metaKey($dataset), []);

        return is_array($cached) ? $cached : [];
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function writeMeta(string $dataset, array $meta): void
    {
        if ($this->usingNativeRedis()) {
            try {
                Redis::connection($this->redisConnectionName())->set(
                    $this->metaKey($dataset),
                    json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                );

                return;
            } catch (\Throwable) {
                $this->markRedisUnavailable();
            }
        }

        $this->fallbackStore()->forever($this->metaKey($dataset), $meta);
    }

    /**
     * @param  array<string, string>  $rawEntries
     * @return array<int, array<string, mixed>>
     */
    private function decodeEntries(array $rawEntries): array
    {
        $rows = [];
        foreach ($rawEntries as $encoded) {
            if (is_array($encoded)) {
                $rows[] = $encoded;

                continue;
            }
            $decoded = json_decode((string) $encoded, true);
            if (is_array($decoded)) {
                $rows[] = $decoded;
            }
        }

        return $rows;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $filters
     * @return array<int, array<string, mixed>>
     */
    private function applyFilters(array $rows, array $filters): array
    {
        $from = isset($filters['from']) ? (string) $filters['from'] : null;
        $to = isset($filters['to']) ? (string) $filters['to'] : null;
        $dateField = (string) ($filters['date_field'] ?? 'watermark');

        if ($from !== null || $to !== null) {
            $rows = array_values(array_filter($rows, function (array $row) use ($dateField, $from, $to): bool {
                $value = substr((string) ($row[$dateField] ?? $row['watermark'] ?? ''), 0, 10);
                if ($value === '') {
                    return true;
                }
                if ($from !== null && $value < $from) {
                    return false;
                }
                if ($to !== null && $value > $to) {
                    return false;
                }

                return true;
            }));
        }

        usort($rows, static fn (array $a, array $b): int => strcmp((string) ($b['watermark'] ?? ''), (string) ($a['watermark'] ?? '')));

        if (isset($filters['limit']) && (int) $filters['limit'] > 0) {
            return array_slice($rows, 0, (int) $filters['limit']);
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(string $dataset): array
    {
        $datasets = $this->datasets();
        if (! isset($datasets[$dataset])) {
            throw new InvalidArgumentException("Dataset incremental cache [{$dataset}] tidak terdaftar.");
        }

        return $datasets[$dataset];
    }

    private function usingNativeRedis(): bool
    {
        if ($this->cacheStoreName() !== 'redis' || ! (bool) config('simrs.incremental_enabled', true)) {
            return false;
        }
        $now = time();
        if (self::$redisUnavailableUntil > $now) {
            return false;
        }
        try {
            $until = (int) Cache::store((string) config('simrs.cache_fallback_store', 'file'))->get(self::COOLDOWN_CACHE_KEY, 0);
            if ($until > $now) {
                self::$redisUnavailableUntil = $until;

                return false;
            }
        } catch (\Throwable) {
        }

        return true;
    }

    private function markRedisUnavailable(): void
    {
        $cooldown = max(10, (int) config('simrs.cache_failure_cooldown', 60));
        $until = time() + $cooldown;
        self::$redisUnavailableUntil = $until;
        try {
            Cache::store((string) config('simrs.cache_fallback_store', 'file'))->put(self::COOLDOWN_CACHE_KEY, $until, $cooldown);
        } catch (\Throwable) {
        }
    }

    private function cacheStoreName(): string
    {
        return (string) config('simrs.cache_store', config('cache.default', 'redis'));
    }

    private function redisConnectionName(): string
    {
        return (string) config('simrs.incremental_redis_connection', 'incremental');
    }

    private function lockStore(): Repository
    {
        if ($this->cacheStoreName() === 'redis' && ! $this->usingNativeRedis()) {
            return $this->fallbackStore();
        }
        try {
            return Cache::store($this->cacheStoreName());
        } catch (\Throwable) {
            $this->markRedisUnavailable();

            return $this->fallbackStore();
        }
    }

    private function metaStore(): Repository
    {
        return $this->lockStore();
    }

    private function fallbackStore(): Repository
    {
        $store = $this->cacheStoreName();
        if ($store !== 'redis') {
            return Cache::store($store);
        }

        return Cache::store((string) config('simrs.cache_fallback_store', 'file'));
    }

    private function hashKey(string $dataset): string
    {
        return self::KEY_PREFIX.":data:{$dataset}";
    }

    private function metaKey(string $dataset): string
    {
        return self::KEY_PREFIX.":meta:{$dataset}";
    }

    private function lockKey(string $dataset): string
    {
        return self::KEY_PREFIX.":lock:{$dataset}";
    }

    private function revisionKey(string $dataset): string
    {
        return self::KEY_PREFIX.":rev:{$dataset}";
    }
}
