<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\IncrementalCacheService;
use App\Services\Simrs\CashierReport;
use App\Services\Simrs\FinanceReport;
use App\Services\Simrs\LogisticsReport;
use App\Services\Simrs\PharmacyReport;
use App\Services\Simrs\QualityReport;
use App\Services\Simrs\ReadOnlySimrs;
use App\Services\Simrs\ReportManager;
use App\Services\Simrs\ServiceVolumeReport;
use App\Services\Simrs\SimrsCache;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class IncrementalCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_initial_load_then_delta_sync_queries_only_new_rows_and_preserves_existing_hash_entries(): void
    {
        config(['simrs.cache_store' => 'array', 'simrs.incremental_enabled' => true]);
        Cache::store('array')->flush();

        $capturedQueries = [];
        $capturedBindings = [];
        $call = 0;

        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock) use (&$capturedQueries, &$capturedBindings, &$call): void {
            $mock->shouldReceive('select')->twice()->andReturnUsing(function (string $sql, array $bindings) use (&$capturedQueries, &$capturedBindings, &$call): Collection {
                $call++;
                $capturedQueries[] = $sql;
                $capturedBindings[] = $bindings;

                if ($call === 1) {
                    return collect([
                        (object) ['no_rawat' => '2026/12/08/000001', 'tgl_registrasi' => '2026-12-08', 'jam_reg' => '08:00:00', 'stts' => 'Sudah', 'watermark' => '2026-12-08 08:00:00'],
                        (object) ['no_rawat' => '2026/12/08/000002', 'tgl_registrasi' => '2026-12-08', 'jam_reg' => '08:15:00', 'stts' => 'Belum', 'watermark' => '2026-12-08 08:15:00'],
                    ]);
                }

                return collect([
                    (object) ['no_rawat' => '2026/12/08/000002', 'tgl_registrasi' => '2026-12-08', 'jam_reg' => '08:20:00', 'stts' => 'Sudah', 'watermark' => '2026-12-08 08:20:00'],
                    (object) ['no_rawat' => '2026/12/08/000003', 'tgl_registrasi' => '2026-12-08', 'jam_reg' => '08:25:00', 'stts' => 'Belum', 'watermark' => '2026-12-08 08:25:00'],
                ]);
            });
        });

        $service = app(IncrementalCacheService::class);

        // 1. Cold Cache -> Initial Load
        $firstSync = $service->syncDeltaData('reg_periksa');
        $this->assertSame('initial_load', $firstSync['mode']);
        $this->assertSame(2, $firstSync['synced_rows']);
        $this->assertSame(2, $firstSync['total_rows']);
        $this->assertSame('2026-12-08 08:15:00', $firstSync['watermark']);
        $this->assertStringContainsString('WHERE r.tgl_registrasi >= ?', $capturedQueries[0]);

        // 2. Fast retrieval reads from cache without hitting DB
        $cached = $service->getAllData('reg_periksa');
        $this->assertSame('redis_hit', $cached['source']);
        $this->assertSame(2, $cached['count']);

        // 3. 10 minutes later -> ONLY delta query with `watermark > last_watermark`
        $secondSync = $service->syncDeltaData('reg_periksa');
        $this->assertSame('delta_sync', $secondSync['mode']);
        $this->assertSame(2, $secondSync['synced_rows']);
        $this->assertSame(3, $secondSync['total_rows']);
        $this->assertSame('2026-12-08 08:25:00', $secondSync['watermark']);
        $this->assertStringContainsString("WHERE CONCAT(r.tgl_registrasi, ' ', r.jam_reg) > ?", $capturedQueries[1]);
        $this->assertSame(['2026-12-08 08:15:00'], $capturedBindings[1]);

        // 4. Merged hash preserves old row 000001, updates 000002, adds 000003
        $merged = collect($service->getAllData('reg_periksa')['data'])->keyBy('no_rawat');
        $this->assertCount(3, $merged);
        $this->assertSame('Sudah', $merged['2026/12/08/000001']['stts']);
        $this->assertSame('Sudah', $merged['2026/12/08/000002']['stts']);
        $this->assertSame('Belum', $merged['2026/12/08/000003']['stts']);
        $this->assertGreaterThanOrEqual(2, $service->moduleRevision('dashboard'));
    }

    public function test_atomic_lock_prevents_overlapping_incremental_sync(): void
    {
        config(['simrs.cache_store' => 'array', 'simrs.incremental_enabled' => true]);
        Cache::store('array')->flush();

        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('select');
        });

        $lock = Cache::store('array')->lock('simrs:inc:v1:lock:reg_periksa', 60);
        $this->assertTrue($lock->get());

        try {
            $result = app(IncrementalCacheService::class)->syncDeltaData('reg_periksa');
            $this->assertSame('skipped_locked', $result['status']);
            $this->assertSame(0, $result['synced_rows']);
        } finally {
            $lock->release();
        }
    }

    public function test_force_refresh_clears_hash_and_runs_fresh_initial_load(): void
    {
        config(['simrs.cache_store' => 'array', 'simrs.incremental_enabled' => true]);
        Cache::store('array')->flush();

        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->twice()->andReturn(
                collect([
                    (object) ['tanggal' => '2026-12-07', 'total' => 1000000, 'watermark' => '2026-12-07'],
                    (object) ['tanggal' => '2026-12-08', 'total' => 2000000, 'watermark' => '2026-12-08'],
                ]),
                collect([
                    (object) ['tanggal' => '2026-12-08', 'total' => 2500000, 'watermark' => '2026-12-08'],
                ])
            );
        });

        $service = app(IncrementalCacheService::class);
        $service->syncDeltaData('pendapatan_harian');
        $this->assertSame(2, $service->status('pendapatan_harian')['rows_count']);

        $refreshed = $service->forceRefresh('pendapatan_harian');
        $this->assertSame('initial_load', $refreshed['mode']);
        $this->assertSame(1, $refreshed['total_rows']);
        $this->assertSame(2500000, (int) $service->getAllData('pendapatan_harian')['data'][0]['total']);
    }

    public function test_report_manager_preserves_historical_cache_while_invalidating_active_reports_on_delta(): void
    {
        config(['simrs.cache_store' => 'array', 'simrs.incremental_enabled' => true]);
        Cache::store('array')->flush();
        CarbonImmutable::setTestNow('2026-12-08 10:00:00');

        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->once()->andReturn(collect([
                (object) ['no_rawat' => '2026/12/08/000099', 'tgl_registrasi' => '2026-12-08', 'jam_reg' => '09:50:00', 'watermark' => '2026-12-08 09:50:00'],
            ]));
        });

        $services = Mockery::mock(ServiceVolumeReport::class);
        $services->shouldReceive('get')->times(3)->andReturn(['summary' => ['Total' => 10], 'sections' => []]);

        $incremental = app(IncrementalCacheService::class);
        $manager = new ReportManager(
            $services,
            Mockery::mock(LogisticsReport::class),
            Mockery::mock(PharmacyReport::class),
            Mockery::mock(FinanceReport::class),
            Mockery::mock(QualityReport::class),
            Mockery::mock(CashierReport::class),
            app(SimrsCache::class),
            $incremental,
        );

        $historical = CarbonImmutable::parse('2026-10-01');
        $today = CarbonImmutable::parse('2026-12-08');

        // Initial misses (2 calls)
        $manager->get('pelayanan', 'rawat-jalan', $historical, $historical);
        $manager->get('pelayanan', 'rawat-jalan', $today, $today);

        // Delta sync bumps `pelayanan` revision
        $incremental->syncDeltaData('reg_periksa');

        // Historical report MUST still hit cache (0 additional calls)
        $histResult = $manager->get('pelayanan', 'rawat-jalan', $historical, $historical);
        $this->assertTrue($histResult['_cache']['hit']);

        // Today's report refreshes under new revision (3rd call)
        $todayResult = $manager->get('pelayanan', 'rawat-jalan', $today, $today);
        $this->assertFalse($todayResult['_cache']['hit']);

        CarbonImmutable::setTestNow();
    }

    public function test_sync_command_and_controller_endpoints_serve_redis_data_and_enforce_permissions(): void
    {
        config(['simrs.cache_store' => 'array', 'simrs.incremental_enabled' => true]);
        Cache::store('array')->flush();

        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->twice()->andReturn(
                collect([
                    (object) ['nobooking' => 'BK001', 'no_rawat' => '2026/12/08/000001', 'tanggalperiksa' => '2026-12-08', 'status' => 'Checkin', 'watermark' => '2026-12-08'],
                ]),
                collect([
                    (object) ['nobooking' => 'BK002', 'no_rawat' => '2026/12/08/000002', 'tanggalperiksa' => '2026-12-08', 'status' => 'Checkin', 'watermark' => '2026-12-08'],
                ])
            );
        });

        // CLI Command
        $this->artisan('cache:sync-incremental --dataset=mobile_jkn --skip-warm')
            ->expectsOutputToContain('mobile_jkn')
            ->assertSuccessful();

        $this->assertSame('initial_load', app(IncrementalCacheService::class)->status('mobile_jkn')['last_sync_mode']);

        $viewer = $this->userWithPermissions(['dashboard.view']);
        $admin = $this->userWithPermissions(['dashboard.view', 'admin.manage']);

        // Fast retrieval endpoint reads directly from cache
        $this->actingAs($viewer)->getJson('/cache-inkremental/mobile_jkn')
            ->assertOk()
            ->assertJsonPath('dataset', 'mobile_jkn')
            ->assertJsonPath('source', 'redis_hit')
            ->assertJsonPath('count', 1);

        $this->actingAs($viewer)->getJson('/cache-inkremental/status')
            ->assertOk()
            ->assertJsonPath('interval_minutes', 10)
            ->assertJsonPath('datasets.mobile_jkn.initialized', true);

        // Non-admin cannot trigger sync / force refresh
        $this->actingAs($viewer)->postJson('/administrasi/cache-inkremental/sync', ['dataset' => 'mobile_jkn'])
            ->assertForbidden();

        // Admin can trigger delta sync with audit trail
        $this->actingAs($admin)->postJson('/administrasi/cache-inkremental/sync', ['dataset' => 'mobile_jkn'])
            ->assertOk()
            ->assertJsonPath('result.mode', 'delta_sync')
            ->assertJsonPath('result.total_rows', 2);

        $this->assertDatabaseHas('audit_logs', ['event' => 'incremental_cache.sync']);
    }

    /**
     * @param  array<int, string>  $permissionNames
     */
    private function userWithPermissions(array $permissionNames): User
    {
        $user = User::factory()->create();
        $role = Role::query()->firstOrCreate(['name' => 'inc-test-'.implode('-', $permissionNames)], ['label' => 'Incremental Test']);
        $permissions = collect($permissionNames)->map(fn (string $name) => Permission::query()->firstOrCreate(['name' => $name], ['label' => $name]));
        $role->permissions()->syncWithoutDetaching($permissions->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }
}
