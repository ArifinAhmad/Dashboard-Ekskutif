<?php

namespace Tests\Unit;

use App\Services\Simrs\DashboardService;
use App\Services\Simrs\ReadOnlySimrs;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;
use Tests\TestCase;

class DashboardDemographicsTest extends TestCase
{
    public function test_dashboard_returns_all_registered_patient_demographics(): void
    {
        config(['simrs.cache_store' => 'array']);
        Cache::store('array')->flush();
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->times(13)->andReturnUsing(function (string $query): Collection {
                if (str_contains($query, 'GROUP BY tgl_registrasi')) {
                    return collect([(object) ['tanggal' => '2026-11-02', 'total' => 10, 'rawat_jalan' => 8, 'rawat_inap' => 1, 'igd' => 1]]);
                }
                if (str_contains($query, 'COUNT(*) AS total')) {
                    return collect([(object) ['total' => 10, 'igd' => 2, 'rawat_jalan' => 8, 'pasien_baru' => 3, 'pasien_lama' => 7, 'batal' => 0, 'terlayani' => 10]]);
                }
                if (str_contains($query, ' AS masuk')) {
                    return collect([(object) ['masuk' => 1, 'keluar' => 1, 'aktif' => 5, 'meninggal' => 0]]);
                }
                if (str_contains($query, "k.status = 'KOSONG'")) {
                    return collect([(object) ['total' => 20, 'kosong' => 8, 'terisi' => 10, 'dibersihkan' => 1, 'dibooking' => 1, 'perbaikan' => 0]]);
                }
                if (str_contains($query, 'COALESCE(s.nm_sps')) {
                    return collect([(object) ['nama' => 'dr. Contoh', 'spesialisasi' => 'Dokter Umum', 'total' => 10]]);
                }

                return collect([(object) ['label' => 'Kategori', 'total' => 10]]);
            });
        });

        $result = app(DashboardService::class)->get(CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-03'));

        foreach (['ageGroups', 'genders', 'geographies', 'districtPatients', 'educations', 'occupations', 'referrals'] as $key) {
            $this->assertArrayHasKey($key, $result);
            $this->assertSame(10, $result[$key]->sum('total'));
        }
        $this->assertSame(8, (int) $result['beds']->kosong);
        $this->assertSame(10, (int) $result['beds']->terisi);
        $this->assertSame(10, (int) $result['dailyRegistrations']->first()->total);
        $this->assertSame('dr. Contoh', $result['topDoctors']->first()->nama);
        $this->assertTrue($result['dailyRevenue']->isEmpty());
        $this->assertTrue($result['recentPatients']->isEmpty());
    }

    public function test_dashboard_daily_revenue_queries_closing_nota_tables_when_financial_enabled(): void
    {
        config(['simrs.cache_store' => 'array']);
        Cache::store('array')->flush();
        $revenueQuery = '';

        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock) use (&$revenueQuery): void {
            $mock->shouldReceive('select')->times(14)->andReturnUsing(function (string $query) use (&$revenueQuery): Collection {
                if (str_contains($query, 'detail_nota_jalan')) {
                    $revenueQuery = $query;

                    return collect([
                        (object) ['tanggal' => '2026-11-02', 'rawat_jalan' => 1500000, 'rawat_inap' => 2500000, 'farmasi' => 350000, 'lainnya' => 100000, 'total' => 4450000],
                    ]);
                }
                if (str_contains($query, 'GROUP BY tgl_registrasi')) {
                    return collect([(object) ['tanggal' => '2026-11-02', 'total' => 10, 'rawat_jalan' => 8, 'rawat_inap' => 1, 'igd' => 1]]);
                }
                if (str_contains($query, 'COUNT(*) AS total')) {
                    return collect([(object) ['total' => 10, 'igd' => 2, 'rawat_jalan' => 8, 'pasien_baru' => 3, 'pasien_lama' => 7, 'batal' => 0, 'terlayani' => 10]]);
                }
                if (str_contains($query, ' AS masuk')) {
                    return collect([(object) ['masuk' => 1, 'keluar' => 1, 'aktif' => 5, 'meninggal' => 0]]);
                }
                if (str_contains($query, "k.status = 'KOSONG'")) {
                    return collect([(object) ['total' => 20, 'kosong' => 8, 'terisi' => 10, 'dibersihkan' => 1, 'dibooking' => 1, 'perbaikan' => 0]]);
                }
                if (str_contains($query, 'COALESCE(s.nm_sps')) {
                    return collect([(object) ['nama' => 'dr. Contoh', 'spesialisasi' => 'Dokter Umum', 'total' => 10]]);
                }

                return collect([(object) ['label' => 'Kategori', 'total' => 10]]);
            });
        });

        $result = app(DashboardService::class)->get(CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-03'), true, false);

        $this->assertStringContainsString('nota_jalan', $revenueQuery);
        $this->assertStringContainsString('nota_inap', $revenueQuery);
        $this->assertStringContainsString('penjualan', $revenueQuery);
        $this->assertStringNotContainsString('tagihan_sadewa', $revenueQuery);
        $this->assertCount(1, $result['dailyRevenue']);
        $this->assertSame(4450000, (int) $result['dailyRevenue']->first()->total);
    }
}
