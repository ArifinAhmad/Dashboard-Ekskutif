<?php

namespace App\Services\Simrs;

use App\Services\IncrementalCacheService;
use Carbon\CarbonImmutable;

class ReportManager
{
    /** @var array<string, array<string, mixed>> */
    private array $requestCache = [];

    private ?IncrementalCacheService $incremental;

    public function __construct(
        private ServiceVolumeReport $services,
        private LogisticsReport $logistics,
        private PharmacyReport $pharmacy,
        private FinanceReport $finance,
        private QualityReport $quality,
        private CashierReport $cashier,
        private SimrsCache $cache,
        ?IncrementalCacheService $incremental = null,
    ) {
        $this->incremental = $incremental ?? (app()->bound(IncrementalCacheService::class) ? app(IncrementalCacheService::class) : null);
    }

    public function get(string $module, string $report, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $key = $this->cacheKey($module, $report, $from, $to);
        if (isset($this->requestCache[$key])) {
            $cached = $this->requestCache[$key];
            $cached['_cache']['hit'] = true;

            return $cached;
        }
        $ttl = $this->ttl($from, $to);
        $staleTtl = max($ttl * 4, (int) config('simrs.cache_stale_ttl', 3600));
        [$result, $hit, $stale] = $this->cache->rememberStaleWhileRevalidate($key, $ttl, $staleTtl, function () use ($module, $report, $from, $to, $ttl): array {
            $result = $this->resolve($module, $report, $from, $to);
            $result['_cache'] = [
                'hit' => false,
                'stale' => false,
                'stored_at' => now()->toIso8601String(),
                'expires_at' => now()->addSeconds($ttl)->toIso8601String(),
                'ttl' => $ttl,
            ];

            return $result;
        });
        $result['_cache']['hit'] = $hit;
        $result['_cache']['stale'] = $stale;
        $this->requestCache[$key] = $result;

        return $result;
    }

    public function forget(string $module, string $report, CarbonImmutable $from, CarbonImmutable $to): void
    {
        $key = $this->cacheKey($module, $report, $from, $to);
        unset($this->requestCache[$key]);
        $this->cache->forget($key);
    }

    public function has(string $module, string $report, CarbonImmutable $from, CarbonImmutable $to): bool
    {
        $key = $this->cacheKey($module, $report, $from, $to);

        return isset($this->requestCache[$key]) || $this->cache->has($key);
    }

    private function resolve(string $module, string $report, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return match ($module) {
            'pelayanan' => $this->services->get($report, $from, $to),
            'farmasi' => $this->pharmacy->get($report, $from, $to),
            'nonmedis', 'dapur' => $this->logistics->get($module, $report, $from, $to),
            'keuangan' => $this->finance->get($report, $from, $to),
            'mutu' => $this->quality->get($report, $from, $to),
            'kasir' => $this->cashier->get($report, $from, $to),
            default => ['summary' => [], 'sections' => []],
        };
    }

    private function cacheKey(string $module, string $report, CarbonImmutable $from, CarbonImmutable $to): string
    {
        if ($module === 'farmasi' && in_array($report, ['sisa-stok', 'darurat-stok'], true)) {
            $revisionTag = $this->revisionTag($module, CarbonImmutable::today(config('app.timezone')));

            return implode(':', [
                'simrs', 'report', 'schema-v16', config('simrs.report_cache_version'), $revisionTag,
                $module, $report, 'snapshot',
            ]);
        }

        if ($module === 'farmasi' && $report === 'vendor-bulanan') {
            $revisionTag = $this->revisionTag($module, $to);

            return implode(':', [
                'simrs', 'report', 'schema-v16', config('simrs.report_cache_version'), $revisionTag,
                $module, $report, 'year-'.$from->year,
            ]);
        }

        $revisionTag = $this->revisionTag($module, $to);

        return implode(':', [
            'simrs', 'report', 'schema-v16', config('simrs.report_cache_version'), $revisionTag,
            $module, $report, $from->toDateString(), $to->toDateString(),
        ]);
    }

    private function revisionTag(string $module, CarbonImmutable $to): string
    {
        if (! config('simrs.incremental_enabled', true)) {
            return 'rev-0';
        }
        $today = CarbonImmutable::today(config('app.timezone'));
        if ($to->lessThan($today->subDays((int) config('simrs.report_cache_recent_days', 7)))) {
            return 'rev-hist';
        }
        $revision = ($this->incremental ?? app(IncrementalCacheService::class))->moduleRevision($module);

        return "rev-{$revision}";
    }

    private function ttl(CarbonImmutable $from, CarbonImmutable $to): int
    {
        $today = CarbonImmutable::today(config('app.timezone'));
        if ($from->diffInDays($to) >= 60) {
            return max(1800, (int) config('simrs.report_cache_recent_ttl', 900));
        }
        if ($to->greaterThanOrEqualTo($today)) {
            return config('simrs.report_cache_today_ttl');
        }
        if ($to->greaterThanOrEqualTo($today->subDays(config('simrs.report_cache_recent_days')))) {
            return config('simrs.report_cache_recent_ttl');
        }

        return config('simrs.report_cache_history_ttl');
    }
}
