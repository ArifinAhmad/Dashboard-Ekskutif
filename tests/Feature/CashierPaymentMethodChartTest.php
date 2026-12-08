<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Simrs\ReadOnlySimrs;
use App\Services\Simrs\ReportManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class CashierPaymentMethodChartTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_menu_unifies_payment_and_revenue_into_single_dashboard_pendapatan(): void
    {
        $this->assertSame(
            ['dashboard-pendapatan'],
            array_keys(config('reports.kasir.reports')),
        );
        $this->assertSame('Dashboard Pendapatan', config('reports.kasir.reports.dashboard-pendapatan.label'));
        $this->assertSame('chart', config('reports.kasir.reports.dashboard-pendapatan.presentation'));
    }

    public function test_dashboard_pendapatan_renders_vue_dashboard_without_exports_and_removes_legacy_submenus(): void
    {
        $user = $this->cashierUser(['report.export']);
        $this->mock(ReadOnlySimrs::class, fn (MockInterface $mock) => $mock->shouldReceive('healthy')->once()->andReturnTrue());
        $this->mock(ReportManager::class, function (MockInterface $mock): void {
            $mock->shouldReceive('has')->once()->andReturnFalse();
            $mock->shouldReceive('get')->once()->andReturn([
                'summary' => [
                    'Total Pendapatan Non-BPJS' => 300000,
                    'Pendapatan Rawat Jalan' => 175000,
                    'Pendapatan Rawat Inap' => 125000,
                    'Jumlah Cara Bayar' => 2,
                ],
                'summary_formats' => [
                    'Total Pendapatan Non-BPJS' => 'currency',
                    'Pendapatan Rawat Jalan' => 'currency',
                    'Pendapatan Rawat Inap' => 'currency',
                    'Jumlah Cara Bayar' => 'number',
                ],
                'sections' => [
                    [
                        'title' => 'Pendapatan & Pembayaran Per Cara Bayar (Non-BPJS)',
                        'columns' => ['cara_bayar' => 'Cara Bayar', 'rawat_jalan' => 'Rawat Jalan', 'rawat_inap' => 'Rawat Inap', 'transaksi' => 'Transaksi', 'total' => 'Total'],
                        'formats' => ['rawat_jalan' => 'currency', 'rawat_inap' => 'currency', 'transaksi' => 'number', 'total' => 'currency'],
                        'chart' => ['category' => 'cara_bayar', 'series' => ['rawat_jalan' => 'Rawat Jalan', 'rawat_inap' => 'Rawat Inap'], 'type' => 'bar', 'scalar_key' => 'total'],
                        'rows' => collect([
                            (object) ['cara_bayar' => 'UMUM', 'rawat_jalan' => 100000, 'rawat_inap' => 50000, 'transaksi' => 3, 'total' => 150000],
                            (object) ['cara_bayar' => 'Asuransi Swasta', 'rawat_jalan' => 75000, 'rawat_inap' => 75000, 'transaksi' => 2, 'total' => 150000],
                        ]),
                    ],
                    [
                        'title' => 'Tren Pendapatan Non-BPJS Harian',
                        'columns' => ['periode' => 'Periode', 'rawat_jalan' => 'Rawat Jalan', 'rawat_inap' => 'Rawat Inap', 'total' => 'Total'],
                        'formats' => ['rawat_jalan' => 'currency', 'rawat_inap' => 'currency', 'total' => 'currency'],
                        'chart' => ['category' => 'periode', 'series' => ['rawat_jalan' => 'Rawat Jalan', 'rawat_inap' => 'Rawat Inap', 'total' => 'Total'], 'type' => 'area'],
                        'rows' => collect([
                            (object) ['periode' => '01-11-2026', 'rawat_jalan' => 175000, 'rawat_inap' => 125000, 'total' => 300000],
                        ]),
                    ],
                ],
            ]);
        });

        $this->actingAs($user)
            ->get('/laporan/kasir/dashboard-pendapatan?from=2026-11-01&to=2026-11-02')
            ->assertOk()
            ->assertSee('data-administrative-report-vue-root', false)
            ->assertSee('data-administrative-report-initial-state', false)
            ->assertSee('"report":"dashboard-pendapatan"', false)
            ->assertSee('UMUM')
            ->assertSee('Asuransi Swasta')
            ->assertSee('Tren Pendapatan Non-BPJS Harian')
            ->assertDontSee('<table', false)
            ->assertDontSee('excel-button', false)
            ->assertDontSee('pdf-button', false);

        $this->actingAs($user)->get('/laporan/kasir/dashboard-pendapatan/ekspor?from=2026-11-01&to=2026-11-02')->assertNotFound();
        $this->actingAs($user)->get('/laporan/kasir/dashboard-pendapatan/ekspor-pdf?from=2026-11-01&to=2026-11-02')->assertNotFound();
        $this->actingAs($user)->get('/laporan/kasir/pembayaran-cara-bayar')->assertNotFound();
        $this->actingAs($user)->get('/laporan/kasir/pendapatan-cara-bayar')->assertNotFound();
    }

    private function cashierUser(array $extraPermissions = []): User
    {
        $user = User::factory()->create();
        $permissions = collect(['cashier.view', ...$extraPermissions])->map(fn (string $name) => Permission::query()->create(['name' => $name, 'label' => $name]));
        $role = Role::query()->create(['name' => 'cashier-chart', 'label' => 'Cashier Chart']);
        $role->permissions()->attach($permissions);
        $user->roles()->attach($role);

        return $user;
    }
}
