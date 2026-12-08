<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Simrs\ReadOnlySimrs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class AdministrativeReportCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_tata_usaha_contains_unified_dashboard_pendapatan_and_three_finance_reports(): void
    {
        $this->assertSame(['dashboard-pendapatan'], array_keys(config('reports.kasir.reports')));
        $this->assertSame(['rekening-tahun', 'saldo-bulanan', 'laporan-keuangan'], array_keys(config('reports.keuangan.reports')));
    }

    public function test_removed_administrative_reports_return_not_found(): void
    {
        $user = $this->userWithPermissions(['cashier.view', 'finance.view']);

        foreach (['pembayaran-cara-bayar', 'pendapatan-cara-bayar', 'piutang-akun', 'hutang-farmasi', 'piutang-pasien', 'piutang-obat'] as $report) {
            $module = in_array($report, ['pembayaran-cara-bayar', 'pendapatan-cara-bayar', 'piutang-akun'], true) ? 'kasir' : 'keuangan';
            $this->actingAs($user)->get("/laporan/{$module}/{$report}")->assertNotFound();
        }
    }

    public function test_three_financial_reports_keep_valid_dispatcher_queries(): void
    {
        $user = $this->userWithPermissions(['finance.view']);
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('healthy')->times(3)->andReturnTrue();
            $mock->shouldReceive('select')->times(3)->andReturn(collect());
        });

        foreach (['rekening-tahun', 'saldo-bulanan', 'laporan-keuangan'] as $report) {
            $this->actingAs($user)->get("/laporan/keuangan/{$report}?from=2026-01-01&to=2026-12-31")->assertOk();
        }
    }

    public function test_all_tata_usaha_reports_render_vue_dashboard_payload(): void
    {
        $user = $this->userWithPermissions(['cashier.view', 'finance.view']);
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('healthy')->times(4)->andReturnTrue();
            $mock->shouldReceive('select')->times(5)->andReturn(collect());
        });

        foreach ([
            ['kasir', 'dashboard-pendapatan'],
            ['keuangan', 'rekening-tahun'], ['keuangan', 'saldo-bulanan'], ['keuangan', 'laporan-keuangan'],
        ] as [$module, $report]) {
            $this->actingAs($user)->get("/laporan/{$module}/{$report}?from=2026-01-01&to=2026-12-31")
                ->assertOk()
                ->assertSee('data-administrative-report-vue-root', false)
                ->assertSee('data-administrative-report-initial-state', false)
                ->assertSee('"report":"'.$report.'"', false)
                ->assertDontSee('data-report-chart', false);
        }
    }

    private function userWithPermissions(array $permissionNames): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'administrative-test', 'label' => 'Administrative Test']);
        $permissions = collect($permissionNames)->map(fn (string $name) => Permission::query()->firstOrCreate(['name' => $name], ['label' => $name]));
        $role->permissions()->attach($permissions);
        $user->roles()->attach($role);

        return $user;
    }
}
