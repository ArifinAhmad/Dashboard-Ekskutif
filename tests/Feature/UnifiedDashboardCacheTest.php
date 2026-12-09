<?php

namespace Tests\Feature;

use App\Models\InovasiPgts;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\DashboardCacheService;
use App\Services\Simrs\DashboardService;
use App\Services\Simrs\ReportManager;
use App\Services\Simrs\SimrsCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;
use Tests\TestCase;

class UnifiedDashboardCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_simrs_cache_stale_while_revalidate_serves_fresh_and_stale_hits_without_blocking(): void
    {
        config(['simrs.cache_store' => 'array', 'simrs.cache_fallback_store' => 'array']);
        Cache::store('array')->flush();
        $cache = app(SimrsCache::class);
        $calls = 0;

        [$first, $firstHit, $firstStale] = $cache->rememberStaleWhileRevalidate('swr:test', 60, 600, function () use (&$calls): array {
            $calls++;

            return ['total' => 42];
        });

        $this->assertFalse($firstHit);
        $this->assertFalse($firstStale);
        $this->assertSame(['total' => 42], $first);

        [$second, $secondHit, $secondStale] = $cache->rememberStaleWhileRevalidate('swr:test', 60, 600, fn () => throw new \RuntimeException('Should hit cache'));
        $this->assertTrue($secondHit);
        $this->assertFalse($secondStale);
        $this->assertSame(['total' => 42], $second);

        // Simulate expired soft-TTL while still inside stale window
        $raw = Cache::store('array')->get('swr:test');
        $raw['fresh_until'] = time() - 10;
        Cache::store('array')->put('swr:test', $raw, 600);

        [$third, $thirdHit, $thirdStale] = $cache->rememberStaleWhileRevalidate('swr:test', 60, 600, fn () => ['total' => 99]);
        $this->assertTrue($thirdHit);
        $this->assertTrue($thirdStale);
        $this->assertSame(['total' => 42], $third);
        $this->assertSame(1, $calls);
    }

    public function test_dashboard_cache_service_invalidates_only_target_domain_in_constant_time(): void
    {
        config(['simrs.cache_store' => 'array', 'simrs.cache_fallback_store' => 'array']);
        Cache::store('array')->flush();
        $service = app(DashboardCacheService::class);
        $qualityCalls = 0;
        $innovationCalls = 0;

        $service->remember('quality', 'upp:2026', function () use (&$qualityCalls): array {
            $qualityCalls++;

            return ['v' => $qualityCalls];
        });
        $service->remember('innovation', 'pgts:all', function () use (&$innovationCalls): array {
            $innovationCalls++;

            return ['v' => $innovationCalls];
        });

        // Invalidate ONLY quality domain
        $service->invalidate('quality');

        $qualityAfter = $service->remember('quality', 'upp:2026', function () use (&$qualityCalls): array {
            $qualityCalls++;

            return ['v' => $qualityCalls];
        });
        $innovationAfter = $service->remember('innovation', 'pgts:all', function () use (&$innovationCalls): array {
            $innovationCalls++;

            return ['v' => $innovationCalls];
        });

        $this->assertSame(['v' => 2], $qualityAfter);
        $this->assertSame(['v' => 1], $innovationAfter);
        $this->assertSame(2, $qualityCalls);
        $this->assertSame(1, $innovationCalls);
    }

    public function test_innovation_and_quality_mutations_automatically_invalidate_cached_dashboards(): void
    {
        config(['simrs.cache_store' => 'array', 'simrs.cache_fallback_store' => 'array']);
        Cache::store('array')->flush();

        $user = $this->userWithPermissions(['dashboard.view', 'quality-indicator.manage', 'innovation.manage']);
        $this->actingAs($user)->get('/input-inovasi/pgts')->assertOk();

        $beforeVersion = app(DashboardCacheService::class)->version('innovation');

        $this->actingAs($user)->post('/input-inovasi/pgts', [
            'tahun' => 2026,
            'periode' => 'JAN - JUNI',
            'jumlah_sekolah' => 12,
            'total_siswa' => 450,
        ])->assertRedirect();

        $afterVersion = app(DashboardCacheService::class)->version('innovation');
        $this->assertSame($beforeVersion + 1, $afterVersion);
        $this->assertSame(1, InovasiPgts::query()->count());

        $response = $this->actingAs($user)->get('/input-inovasi/pgts')->assertOk();
        $response->assertSee('"total_siswa":450', false);
    }

    public function test_warm_all_dashboards_command_warms_main_dashboard_and_selected_reports(): void
    {
        $this->mock(DashboardService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('get')->once()->andReturn(['dailyRevenue' => collect()]);
            $mock->shouldReceive('statistics')->times(6)->andReturn(['series' => collect(), 'summary' => []]);
        });
        $this->mock(ReportManager::class, function (MockInterface $mock): void {
            $mock->shouldReceive('get')->times(4)->andReturn(['summary' => [], 'sections' => []]);
        });

        $this->artisan('simrs:warm-all --date=2026-12-09 --reports=pelayanan:rawat-jalan,farmasi:sisa-stok')
            ->expectsOutputToContain('READY dashboard-utama')
            ->expectsOutputToContain('READY pelayanan/rawat-jalan')
            ->expectsOutputToContain('READY farmasi/sisa-stok')
            ->assertSuccessful();
    }

    /**
     * @param  array<int, string>  $permissionNames
     */
    private function userWithPermissions(array $permissionNames): User
    {
        $user = User::factory()->create();
        $role = Role::query()->firstOrCreate(['name' => 'uc-test-'.implode('-', $permissionNames)], ['label' => 'Unified Cache Test']);
        $permissions = collect($permissionNames)->map(fn (string $name) => Permission::query()->firstOrCreate(['name' => $name], ['label' => $name]));
        $role->permissions()->syncWithoutDetaching($permissions->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }
}
