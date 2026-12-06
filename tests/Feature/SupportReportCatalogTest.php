<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Simrs\LogisticsReport;
use App\Services\Simrs\PharmacyReport;
use App\Services\Simrs\ReadOnlySimrs;
use App\Services\Simrs\ReportManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class SupportReportCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_support_catalog_excludes_requested_reports_and_keeps_expected_reports(): void
    {
        $this->assertSame([
            'sisa-stok', 'darurat-stok', 'kedaluwarsa', 'hibah', 'penjualan', 'pemberian-obat',
            'stok-keluar', 'retur-pasien', 'obat-per-poli', 'obat-per-dokter', 'vendor-bulanan',
        ], array_keys(config('reports.farmasi.reports')));
        $this->assertSame(['sisa-stok', 'hibah', 'stok-keluar', 'vendor-bulanan'], array_keys(config('reports.nonmedis.reports')));
        $this->assertSame(['sisa-stok', 'hibah', 'stok-keluar', 'vendor-bulanan'], array_keys(config('reports.dapur.reports')));
    }

    public function test_radiology_is_in_service_navigation_and_uses_support_vue_dashboard(): void
    {
        $service = collect(config('navigation.pelayanan.modules.pelayanan.except'));
        $support = collect(config('navigation.penunjang.modules.pelayanan.only'));

        $this->assertFalse($service->contains('radiologi'));
        $this->assertTrue($support->contains('laboratorium'));
        $this->assertFalse($support->contains('radiologi'));
    }

    public function test_removed_support_routes_return_not_found(): void
    {
        $user = $this->userWithPermissions(['pharmacy.view', 'logistics.view']);
        foreach ([
            ['farmasi', 'stok-tidak-bergerak'], ['farmasi', 'pengadaan'], ['farmasi', 'penerimaan'],
            ['farmasi', 'piutang'], ['farmasi', 'retur-supplier'], ['nonmedis', 'pengadaan'],
            ['nonmedis', 'penerimaan'], ['nonmedis', 'retur-supplier'], ['dapur', 'pengadaan'],
            ['dapur', 'penerimaan'], ['dapur', 'retur-supplier'],
        ] as [$module, $report]) {
            $this->actingAs($user)->get("/laporan/{$module}/{$report}")->assertNotFound();
        }
    }

    public function test_remaining_support_reports_render_vue_dashboard_payload(): void
    {
        $user = $this->userWithPermissions(['service.view', 'pharmacy.view', 'logistics.view']);
        $reports = [
            ['pelayanan', 'laboratorium'],
            ['pelayanan', 'radiologi'],
            ...collect(config('reports.farmasi.reports'))->keys()->map(fn ($report) => ['farmasi', $report])->all(),
            ...collect(config('reports.nonmedis.reports'))->keys()->map(fn ($report) => ['nonmedis', $report])->all(),
            ...collect(config('reports.dapur.reports'))->keys()->map(fn ($report) => ['dapur', $report])->all(),
        ];
        $this->mock(ReadOnlySimrs::class, fn (MockInterface $mock) => $mock->shouldReceive('healthy')->times(count($reports))->andReturnTrue());
        $this->mock(ReportManager::class, function (MockInterface $mock) use ($reports): void {
            $mock->shouldReceive('has')->times(count($reports))->andReturnFalse();
            $mock->shouldReceive('get')->times(count($reports))->andReturn([
                'summary' => ['Jumlah item' => 2, 'Total nilai' => 300000],
                'sections' => [[
                    'title' => 'Rincian data',
                    'columns' => ['kode' => 'Kode', 'label' => 'Nama', 'jumlah' => 'Jumlah', 'total' => 'Total'],
                    'formats' => ['jumlah' => 'number', 'total' => 'currency'],
                    'rows' => collect([(object) ['kode' => 'A', 'label' => 'Alpha', 'jumlah' => 2, 'total' => 300000]]),
                ]],
            ]);
        });

        foreach ($reports as [$module, $report]) {
            $this->actingAs($user)->get("/laporan/{$module}/{$report}?from=2026-11-01&to=2026-11-02")
                ->assertOk()
                ->assertSee('data-support-report-vue-root', false)
                ->assertSee('data-support-report-initial-state', false)
                ->assertSee('"report":"'.$report.'"', false)
                ->assertDontSee('data-load-more-table', false);
        }
    }

    public function test_support_payload_excludes_rows_whose_numeric_values_are_all_zero(): void
    {
        $user = $this->userWithPermissions(['pharmacy.view']);
        $this->mock(ReadOnlySimrs::class, fn (MockInterface $mock) => $mock->shouldReceive('healthy')->once()->andReturnTrue());
        $this->mock(ReportManager::class, function (MockInterface $mock): void {
            $mock->shouldReceive('has')->once()->andReturnFalse();
            $mock->shouldReceive('get')->once()->andReturn([
                'summary' => ['Jumlah vendor' => 2, 'Total penerimaan' => 500000],
                'sections' => [[
                    'title' => 'Penerimaan vendor 2026',
                    'columns' => ['kode_suplier' => 'Kode', 'nama_suplier' => 'Vendor', 'bulan_1' => 'Jan', 'bulan_2' => 'Feb', 'total' => 'Total'],
                    'formats' => ['bulan_1' => 'currency', 'bulan_2' => 'currency', 'total' => 'currency'],
                    'rows' => collect([
                        (object) ['kode_suplier' => 'ZERO', 'nama_suplier' => 'Vendor Nol', 'bulan_1' => 0, 'bulan_2' => 0, 'total' => 0],
                        (object) ['kode_suplier' => 'ACTIVE', 'nama_suplier' => 'Vendor Aktif', 'bulan_1' => 500000, 'bulan_2' => 0, 'total' => 500000],
                    ]),
                ]],
            ]);
        });

        $this->actingAs($user)->get('/laporan/farmasi/vendor-bulanan?from=2026-01-01&to=2026-12-31')
            ->assertOk()
            ->assertSee('Vendor Aktif')
            ->assertDontSee('Vendor Nol')
            ->assertSee('"bulan_2":0', false);
    }

    public function test_vendor_queries_require_positive_total(): void
    {
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->twice()->withArgs(
                fn (string $query) => str_contains($query, 'HAVING total > 0'),
                fn (array $bindings) => count($bindings) === 2,
            )->andReturn(collect());
        });

        app(PharmacyReport::class)->get('vendor-bulanan', now()->toImmutable(), now()->toImmutable());
        app(LogisticsReport::class)->get('nonmedis', 'vendor-bulanan', now()->toImmutable(), now()->toImmutable());
    }

    public function test_support_navigation_includes_module_context_for_repeated_labels(): void
    {
        $user = $this->userWithPermissions(['dashboard.view', 'service.view', 'pharmacy.view', 'logistics.view']);
        $html = $this->actingAs($user)->get('/dashboard')->assertOk()->getContent();
        preg_match('/<script type="application\/json" data-frontend-shell>(.*?)<\/script>/s', $html, $matches);
        $shell = json_decode($matches[1] ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $support = collect($shell['groups'])->firstWhere('key', 'penunjang');

        $this->assertEqualsCanonicalizing(
            ['Pelayanan', 'Inventori Farmasi', 'Inventori Nonmedis', 'Inventori Dapur'],
            collect($support['items'])->pluck('moduleLabel')->unique()->values()->all(),
        );
        $this->assertSame(3, collect($support['items'])->where('label', 'Sisa Stok & Nilai Aset')->count());
    }

    private function userWithPermissions(array $permissionNames): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'support-test', 'label' => 'Support Test']);
        $permissions = collect($permissionNames)->map(fn (string $name) => Permission::query()->firstOrCreate(['name' => $name], ['label' => $name]));
        $role->permissions()->attach($permissions);
        $user->roles()->attach($role);

        return $user;
    }
}
