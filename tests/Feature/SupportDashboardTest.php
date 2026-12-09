<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Simrs\ReportManager;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;
use Tests\TestCase;

class SupportDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_support_dashboard_mounts_vue_and_excludes_removed_modules(): void
    {
        $user = User::factory()->create();
        $permission = Permission::query()->create(['name' => 'pharmacy.view', 'label' => 'Farmasi']);
        $role = Role::query()->create(['name' => 'farmasi', 'label' => 'Farmasi']);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);
        $expectedCalls = count(config('reports.farmasi.reports'));
        $this->mock(ReportManager::class, fn (MockInterface $mock) => $mock->shouldReceive('get')->times($expectedCalls)->andReturn([
            'summary' => ['Jumlah' => 1],
            'sections' => [[
                'title' => 'Top Data',
                'columns' => ['label' => 'Kategori', 'total' => 'Jumlah'],
                'formats' => ['total' => 'number'],
                'rows' => collect([(object) ['label' => 'Data A', 'total' => 10]]),
            ]],
        ]));
        $this->actingAs($user)->get('/penunjang')->assertOk()
            ->assertSee('data-support-overview-vue-root', false)
            ->assertSee('data-support-overview-initial-state', false)
            ->assertSee('"chartTitle":"Top Data"', false)
            ->assertSee('"chartFormat":"number"', false)
            ->assertSee('"topRows":[', false)
            ->assertSee('"topMedicines":[', false)
            ->assertDontSee('"report":"radiologi"', false)
            ->assertDontSee('Inventori Nonmedis')->assertDontSee('Inventori Dapur');
    }

    public function test_support_dashboard_formats_darurat_stok_with_medicine_name_stock_and_status(): void
    {
        $user = User::factory()->create();
        $permission = Permission::query()->create(['name' => 'pharmacy.view', 'label' => 'Farmasi']);
        $role = Role::query()->create(['name' => 'farmasi-darurat', 'label' => 'Farmasi']);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        $this->mock(ReportManager::class, function (MockInterface $mock): void {
            $mock->shouldReceive('get')->andReturnUsing(function (string $module, string $report): array {
                if ($report === 'darurat-stok') {
                    return [
                        'summary' => ['Item Darurat Stok' => 2, 'Stok Habis (0)' => 1],
                        'summary_formats' => ['Item Darurat Stok' => 'number', 'Stok Habis (0)' => 'number'],
                        'sections' => [[
                            'title' => 'Defecta / Darurat Stok (Stok Saat Ini vs Batas Minimal)',
                            'columns' => [
                                'kode_brng' => 'Kode',
                                'nama_brng' => 'Nama Barang',
                                'satuan' => 'Satuan',
                                'saat_ini' => 'Stok Saat Ini',
                                'minimal' => 'Batas Minimal',
                                'kekurangan' => 'Kekurangan',
                                'status_stok' => 'Status',
                                'lokasi' => 'Lokasi / Depo',
                            ],
                            'formats' => ['saat_ini' => 'number', 'minimal' => 'number', 'kekurangan' => 'number'],
                            'rows' => collect([
                                (object) [
                                    'kode_brng' => 'OBT001',
                                    'nama_brng' => 'Paracetamol 500mg',
                                    'satuan' => 'Tablet',
                                    'saat_ini' => 0,
                                    'minimal' => 100,
                                    'kekurangan' => 100,
                                    'status_stok' => 'Stok Habis',
                                    'lokasi' => 'Depo Rajal',
                                ],
                                (object) [
                                    'kode_brng' => 'OBT002',
                                    'nama_brng' => 'Amoxicillin 500mg',
                                    'satuan' => 'Kapsul',
                                    'saat_ini' => 15,
                                    'minimal' => 50,
                                    'kekurangan' => 35,
                                    'status_stok' => 'Di Bawah Minimal',
                                    'lokasi' => 'Depo Ranap (15)',
                                ],
                            ]),
                        ]],
                    ];
                }

                return [
                    'summary' => ['Jumlah' => 1],
                    'sections' => [[
                        'title' => 'Top Data',
                        'columns' => ['label' => 'Kategori', 'total' => 'Jumlah'],
                        'formats' => ['total' => 'number'],
                        'rows' => collect([(object) ['label' => 'Data A', 'total' => 10]]),
                    ]],
                ];
            });
        });

        $response = $this->actingAs($user)->get('/penunjang')->assertOk();
        preg_match('/<script type="application\/json" data-support-overview-initial-state>(.*?)<\/script>/s', $response->getContent(), $matches);
        $payload = json_decode($matches[1] ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $darurat = collect($payload['cards'])->firstWhere('report', 'darurat-stok');

        $this->assertSame('darurat-stok', $darurat['cardKind']);
        $this->assertSame('Paracetamol 500mg', $darurat['topRows'][0]['label']);
        $this->assertSame(0, $darurat['topRows'][0]['value']);
        $this->assertSame(100, $darurat['topRows'][0]['minimal']);
        $this->assertSame(100, $darurat['topRows'][0]['kekurangan']);
        $this->assertSame('Stok Habis', $darurat['topRows'][0]['status']);
        $this->assertSame('danger', $darurat['topRows'][0]['statusTone']);
        $this->assertSame('Amoxicillin 500mg', $darurat['topRows'][1]['label']);
        $this->assertSame('Di Bawah Minimal', $darurat['topRows'][1]['status']);
    }

    public function test_support_dashboard_defaults_to_today_and_serves_subsequent_requests_from_cache(): void
    {
        config(['simrs.cache_store' => 'array', 'simrs.cache_fallback_store' => 'array']);
        Cache::store('array')->flush();
        CarbonImmutable::setTestNow('2026-12-09 08:30:00');

        $user = User::factory()->create();
        $permission = Permission::query()->create(['name' => 'pharmacy.view', 'label' => 'Farmasi']);
        $role = Role::query()->create(['name' => 'farmasi-today', 'label' => 'Farmasi']);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        $expectedCalls = count(config('reports.farmasi.reports'));
        $this->mock(ReportManager::class, fn (MockInterface $mock) => $mock->shouldReceive('get')
            ->times($expectedCalls)
            ->withArgs(fn ($module, $report, $from, $to) => $from->toDateString() === '2026-12-09' && $to->toDateString() === '2026-12-09')
            ->andReturn([
                'summary' => ['Jumlah' => 1],
                'sections' => [[
                    'title' => 'Top Data',
                    'columns' => ['label' => 'Kategori', 'total' => 'Jumlah'],
                    'formats' => ['total' => 'number'],
                    'rows' => collect([(object) ['label' => 'Data A', 'total' => 10]]),
                ]],
            ]));

        // First request populates cache with today's range
        $this->actingAs($user)->get('/penunjang')->assertOk()
            ->assertSee('"from":"2026-12-09"', false)
            ->assertSee('"to":"2026-12-09"', false);

        // Second request hits Redis/SWR cache (0 additional ReportManager calls)
        $this->actingAs($user)->get('/penunjang')->assertOk()
            ->assertSee('"from":"2026-12-09"', false);

        // JSON AJAX request also serves straight from cache with hit=true metadata
        $this->actingAs($user)->getJson('/penunjang?from=2026-12-09&to=2026-12-09')
            ->assertOk()
            ->assertJsonPath('from', '2026-12-09')
            ->assertJsonPath('to', '2026-12-09')
            ->assertJsonPath('cache.hit', true);

        CarbonImmutable::setTestNow();
    }
}
