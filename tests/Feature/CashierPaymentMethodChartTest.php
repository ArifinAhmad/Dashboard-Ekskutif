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

    public function test_cashier_menu_only_contains_new_payment_method_reports(): void
    {
        $this->assertSame(
            ['pembayaran-cara-bayar', 'pendapatan-cara-bayar'],
            array_keys(config('reports.kasir.reports')),
        );
        $this->assertSame('chart', config('reports.kasir.reports.pembayaran-cara-bayar.presentation'));
        $this->assertSame('chart', config('reports.kasir.reports.pendapatan-cara-bayar.presentation'));
    }

    public function test_payment_method_report_renders_chart_without_table_or_exports(): void
    {
        $user = $this->cashierUser(['report.export']);
        $this->mock(ReadOnlySimrs::class, fn (MockInterface $mock) => $mock->shouldReceive('healthy')->once()->andReturnTrue());
        $this->mock(ReportManager::class, function (MockInterface $mock): void {
            $mock->shouldReceive('has')->once()->andReturnFalse();
            $mock->shouldReceive('get')->once()->andReturn([
                'summary' => ['Jumlah Cara Bayar' => 2, 'Total' => 300000],
                'sections' => [[
                    'title' => 'Pembayaran Per Cara Bayar',
                    'columns' => ['cara_bayar' => 'Cara Bayar', 'rawat_jalan' => 'Rawat Jalan', 'rawat_inap' => 'Rawat Inap', 'total' => 'Total'],
                    'formats' => ['rawat_jalan' => 'currency', 'rawat_inap' => 'currency', 'total' => 'currency'],
                    'chart' => ['category' => 'cara_bayar', 'series' => ['rawat_jalan' => 'Rawat Jalan', 'rawat_inap' => 'Rawat Inap'], 'type' => 'pie', 'hide_header' => true],
                    'rows' => collect([(object) ['cara_bayar' => 'Tunai', 'rawat_jalan' => 100000, 'rawat_inap' => 50000, 'total' => 150000], (object) ['cara_bayar' => 'Transfer', 'rawat_jalan' => 75000, 'rawat_inap' => 75000, 'total' => 150000]]),
                ]],
            ]);
        });

        $this->actingAs($user)
            ->get('/laporan/kasir/pembayaran-cara-bayar?from=2026-11-01&to=2026-11-02')
            ->assertOk()
            ->assertSee('data-administrative-report-vue-root', false)
            ->assertSee('data-administrative-report-initial-state', false)
            ->assertSee('"report":"pembayaran-cara-bayar"', false)
            ->assertSee('Tunai')
            ->assertSee('Transfer')
            ->assertDontSee('<table', false)
            ->assertDontSee('Urutkan')
            ->assertDontSee('Tampilkan 10 berikutnya')
            ->assertDontSee('excel-button', false)
            ->assertDontSee('pdf-button', false);

        $this->actingAs($user)->get('/laporan/kasir/pembayaran-cara-bayar/ekspor?from=2026-11-01&to=2026-11-02')->assertNotFound();
        $this->actingAs($user)->get('/laporan/kasir/pembayaran-cara-bayar/ekspor-pdf?from=2026-11-01&to=2026-11-02')->assertNotFound();
    }

    public function test_revenue_method_report_renders_grouped_bar_payload(): void
    {
        $user = $this->cashierUser();
        $this->mock(ReadOnlySimrs::class, fn (MockInterface $mock) => $mock->shouldReceive('healthy')->once()->andReturnTrue());
        $this->mock(ReportManager::class, function (MockInterface $mock): void {
            $mock->shouldReceive('has')->once()->andReturnFalse();
            $mock->shouldReceive('get')->once()->andReturn([
                'summary' => ['Jumlah Cara Bayar' => 2, 'Total' => 450000],
                'sections' => [[
                    'title' => 'Pendapatan Per Cara Bayar',
                    'columns' => ['cara_bayar' => 'Cara Bayar', 'rawat_jalan' => 'Rawat Jalan', 'rawat_inap' => 'Rawat Inap', 'total' => 'Total'],
                    'formats' => ['rawat_jalan' => 'currency', 'rawat_inap' => 'currency', 'total' => 'currency'],
                    'chart' => ['category' => 'cara_bayar', 'series' => ['rawat_jalan' => 'Rawat Jalan', 'rawat_inap' => 'Rawat Inap'], 'type' => 'bar', 'hide_header' => false],
                    'rows' => collect([
                        (object) ['cara_bayar' => 'UMUM', 'rawat_jalan' => '125000.00', 'rawat_inap' => '75000.00', 'total' => '200000.00'],
                        (object) ['cara_bayar' => 'BPJS', 'rawat_jalan' => '100000.00', 'rawat_inap' => '150000.00', 'total' => '250000.00'],
                    ]),
                ]],
            ]);
        });

        $this->actingAs($user)
            ->get('/laporan/kasir/pendapatan-cara-bayar?from=2026-11-01&to=2026-11-02')
            ->assertOk()
            ->assertSee('data-administrative-report-vue-root', false)
            ->assertSee('"report":"pendapatan-cara-bayar"', false)
            ->assertSee('"cara_bayar":"UMUM"', false)
            ->assertSee('"rawat_jalan":"125000.00"', false)
            ->assertSee('"rawat_inap":"150000.00"', false)
            ->assertDontSee('Tidak ada data cara bayar pada periode ini.');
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
