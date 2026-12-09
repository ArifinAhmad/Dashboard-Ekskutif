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

class ServiceChartOnlyReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_reports_are_configured_as_chart_only_without_page_heading(): void
    {
        foreach (['rawat-jalan', 'rawat-inap', 'igd'] as $report) {
            $this->assertSame('chart', config("reports.pelayanan.reports.{$report}.presentation"));
            $this->assertTrue(config("reports.pelayanan.reports.{$report}.hide_heading"));
        }
    }

    public function test_outpatient_inpatient_and_emergency_render_vue_payload_without_tables_or_served_metric(): void
    {
        $user = $this->serviceUser();
        $this->mock(ReadOnlySimrs::class, fn (MockInterface $mock) => $mock->shouldReceive('healthy')->times(3)->andReturnTrue());
        $this->mock(ReportManager::class, function (MockInterface $mock): void {
            $mock->shouldReceive('has')->times(3)->andReturnFalse();
            $mock->shouldReceive('get')->times(3)->andReturn([
                'summary' => ['Total kunjungan' => 12, 'Pasien baru' => 5, 'Pasien lama' => 7],
                'sections' => [
                    [
                        'title' => 'Pelayanan Per Cara Bayar',
                        'columns' => ['label' => 'Kategori', 'total' => 'Jumlah'],
                        'formats' => ['total' => 'number'],
                        'rows' => collect(range(1, 40))->map(fn ($index) => (object) ['label' => $index === 1 ? "Asuransi O'Reilly" : ($index === 2 ? 'UMUM "Mandiri" & Mitra' : "Penjamin {$index}"), 'total' => $index]),
                    ],
                    [
                        'title' => 'Pelayanan Pasien Baru & Lama Per Poli',
                        'columns' => ['poli' => 'Poliklinik', 'baru' => 'Baru', 'lama' => 'Lama', 'total' => 'Jumlah'],
                        'formats' => ['baru' => 'number', 'lama' => 'number', 'total' => 'number'],
                        'rows' => collect([(object) ['poli' => 'Poli Umum', 'baru' => 5, 'lama' => 7, 'total' => 12]]),
                    ],
                    [
                        'title' => 'Pelayanan Per Tanggal',
                        'columns' => ['label' => 'Kategori', 'total' => 'Jumlah'],
                        'formats' => ['total' => 'number'],
                        'rows' => collect([(object) ['label' => '01-11-2026', 'total' => 4], (object) ['label' => '02-11-2026', 'total' => 8]]),
                    ],
                    [
                        'title' => 'Pelayanan Per Bulan',
                        'columns' => ['label' => 'Kategori', 'total' => 'Jumlah'],
                        'formats' => ['total' => 'number'],
                        'rows' => collect([(object) ['label' => '11-2026', 'total' => 12]]),
                    ],
                ],
            ]);
        });

        foreach (['rawat-jalan', 'rawat-inap', 'igd'] as $report) {
            $response = $this->actingAs($user)
                ->get("/laporan/pelayanan/{$report}?from=2026-11-01&to=2026-11-02")
                ->assertOk()
                ->assertSee('data-service-report-vue-root', false)
                ->assertSee('data-service-report-initial-state', false)
                ->assertSee('"report":"'.$report.'"', false)
                ->assertSee('"periodGroup":"daily"', false)
                ->assertSee('"periodGroup":"monthly"', false)
                ->assertSee('"chartType":"area"', false)
                ->assertDontSee('"chartType":"bar"', false)
                ->assertDontSee('"chartType":"donut"', false)
                ->assertSee('Penjamin 40', false)
                ->assertSee('"name":"Baru"', false)
                ->assertSee('"name":"Lama"', false)
                ->assertSee('Asuransi O\u0027Reilly', false)
                ->assertSee('UMUM \u0022Mandiri\u0022 \u0026 Mitra', false)
                ->assertDontSee('data-report-chart', false)
                ->assertDontSee('data-service-chart-filter', false)
                ->assertDontSee('data-chart-detail-modal', false)
                ->assertDontSee('page-heading report-heading', false)
                ->assertDontSee('<table', false)
                ->assertDontSee('Terlayani')
                ->assertDontSee('Tampilkan 10 berikutnya');
        }
    }

    public function test_outpatient_payload_exposes_three_top_ten_tabs(): void
    {
        $user = $this->serviceUser();
        $this->mock(ReadOnlySimrs::class, fn (MockInterface $mock) => $mock->shouldReceive('healthy')->once()->andReturnTrue());
        $this->mock(ReportManager::class, function (MockInterface $mock): void {
            $sections = collect([
                '10 Penyakit Terbanyak Rawat Jalan',
                '10 Prosedur ICD-9 Terbanyak Rawat Jalan',
                '10 Tindakan Billing Terbanyak Rawat Jalan',
            ])->map(fn ($title) => [
                'title' => $title,
                'columns' => ['label' => 'Kategori', 'total' => 'Jumlah'],
                'formats' => ['total' => 'number'],
                'rows' => collect([(object) ['label' => $title, 'total' => 10]]),
            ])->all();
            $mock->shouldReceive('has')->once()->andReturnFalse();
            $mock->shouldReceive('get')->once()->andReturn(['summary' => ['Total kunjungan' => 10], 'sections' => $sections]);
        });

        $this->actingAs($user)->get('/laporan/pelayanan/rawat-jalan?from=2026-11-01&to=2026-11-02')
            ->assertOk()
            ->assertSee('10 Penyakit Terbanyak Rawat Jalan', false)
            ->assertSee('10 Prosedur ICD-9 Terbanyak Rawat Jalan', false)
            ->assertSee('10 Tindakan Billing Terbanyak Rawat Jalan', false);
    }

    public function test_outpatient_endpoint_serves_json_for_ajax_period_switching(): void
    {
        $user = $this->serviceUser();
        $this->mock(ReadOnlySimrs::class, fn (MockInterface $mock) => $mock->shouldReceive('healthy')->twice()->andReturnTrue());
        $this->mock(ReportManager::class, function (MockInterface $mock): void {
            $mock->shouldReceive('has')->twice()->andReturnFalse();
            $mock->shouldReceive('get')->twice()->andReturn([
                'summary' => ['Total kunjungan' => 10],
                'mjkn' => ['totalBooking' => 4, 'checkin' => 3],
                'sections' => [[
                    'title' => 'Pelayanan Per Cara Bayar',
                    'columns' => ['label' => 'Kategori', 'total' => 'Jumlah'],
                    'formats' => ['total' => 'number'],
                    'rows' => collect([(object) ['label' => 'BPJS', 'total' => 10]]),
                ]],
            ]);
        });

        // Initial HTML load populates compiled report_payload cache
        $this->actingAs($user)->get('/laporan/pelayanan/rawat-jalan?from=2026-11-01&to=2026-11-02')->assertOk();

        // Subsequent JSON AJAX request serves straight from Redis/cache with cache.hit=true
        $this->actingAs($user)->getJson('/laporan/pelayanan/rawat-jalan?from=2026-11-01&to=2026-11-02')
            ->assertOk()
            ->assertJsonPath('report', 'rawat-jalan')
            ->assertJsonPath('from', '2026-11-01')
            ->assertJsonPath('to', '2026-11-02')
            ->assertJsonPath('mjkn.totalBooking', 4)
            ->assertJsonPath('cache.hit', true);
    }

    private function serviceUser(): User
    {
        $user = User::factory()->create();
        $permission = Permission::query()->create(['name' => 'service.view', 'label' => 'Pelayanan']);
        $role = Role::query()->create(['name' => 'service-charts', 'label' => 'Service Charts']);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        return $user;
    }
}
