<?php

namespace Tests\Unit;

use App\Services\Simrs\SimrsCache;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SimrsCacheTest extends TestCase
{
    public function test_coordinator_resolves_once_and_compresses_large_payload(): void
    {
        config(['simrs.cache_store' => 'array', 'simrs.cache_fallback_store' => 'array', 'simrs.cache_compress_threshold' => 10]);
        Cache::store('array')->flush();
        $calls = 0;
        [$first, $firstHit] = app(SimrsCache::class)->rememberWithHit('test:compressed', 60, function () use (&$calls) {
            $calls++;

            return ['rows' => array_fill(0, 100, str_repeat('x', 100))];
        });
        [$second, $secondHit] = app(SimrsCache::class)->rememberWithHit('test:compressed', 60, fn () => throw new \RuntimeException('resolver should not run'));

        $this->assertFalse($firstHit);
        $this->assertTrue($secondHit);
        $this->assertSame(1, $calls);
        $this->assertSame($first, $second);
        $this->assertSame('gzip', Cache::store('array')->get('test:compressed')['format']);
    }

    public function test_resolver_exception_is_not_retried_as_cache_failure(): void
    {
        config(['simrs.cache_store' => 'array', 'simrs.cache_fallback_store' => 'file']);
        Cache::store('array')->flush();
        $calls = 0;

        try {
            app(SimrsCache::class)->remember('test:resolver-failure', 60, function () use (&$calls): array {
                $calls++;
                throw new \RuntimeException('SIMRS query failed');
            });
            $this->fail('Resolver exception was not propagated.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('SIMRS query failed', $exception->getMessage());
        }

        $this->assertSame(1, $calls);
        $this->assertFalse(Cache::store('array')->has('test:resolver-failure'));
    }
}
