<?php

namespace Tests\Unit;

use App\Services\Simrs\QualityReport;
use App\Services\Simrs\ReadOnlySimrs;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Mockery\MockInterface;
use Tests\TestCase;

class QualityReportQueueSummaryTest extends TestCase
{
    public function test_clinic_and_outpatient_duration_use_single_grouped_query_with_queue_and_average_time(): void
    {
        foreach (['pelayanan-poli', 'pelayanan-ralan'] as $report) {
            $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
                $mock->shouldReceive('select')->once()->andReturn(collect([
                    (object) [
                        'dokter' => 'dr. A',
                        'poli' => 'Poli Umum',
                        'jumlah_antrian' => 10,
                        'valid_count' => 10,
                        'durasi_sum' => 200.0,
                        'sampai_15' => 4,
                        'menit_16_30' => 4,
                        'menit_31_60' => 2,
                        'lebih_60' => 0,
                        'data_tidak_valid' => 0,
                    ],
                    (object) [
                        'dokter' => 'dr. B',
                        'poli' => 'Poli Anak',
                        'jumlah_antrian' => 5,
                        'valid_count' => 5,
                        'durasi_sum' => 175.0,
                        'sampai_15' => 1,
                        'menit_16_30' => 1,
                        'menit_31_60' => 3,
                        'lebih_60' => 0,
                        'data_tidak_valid' => 0,
                    ],
                ]));
            });

            $result = app(QualityReport::class)->get($report, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));

            $this->assertSame(15, $result['summary']['Jumlah Antrian']);
            $this->assertSame(25.0, $result['summary']['Rata-rata Waktu Dilayani (Menit)']);
            $this->assertSame('duration', $result['summary_formats']['Rata-rata Waktu Dilayani (Menit)']);
            $this->assertArrayHasKey('jumlah_antrian', $result['sections'][0]['columns']);
            $this->assertArrayHasKey('rata_rata', $result['sections'][0]['columns']);

            $this->forgetMock(ReadOnlySimrs::class);
        }
    }

    public function test_pharmacy_lab_and_radiology_use_sql_aggregation_with_queue_and_average_time(): void
    {
        foreach (['pelayanan-apotek', 'lab-pa', 'lab-pk', 'lab-mb', 'radiologi'] as $report) {
            $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
                $mock->shouldReceive('select')->once()->andReturnUsing(function (string $query): Collection {
                    $this->assertStringContainsString('COUNT(*) AS total_antrian', $query);

                    return collect([(object) [
                        'total_antrian' => 42,
                        'selesai_dilayani' => 40,
                        'validasi_count' => 42,
                        'validasi_avg' => 8.5,
                        'penyerahan_count' => 40,
                        'penyerahan_avg' => 12.25,
                        'pelayanan_count' => 40,
                        'pelayanan_avg' => 20.75,
                        'permintaan_sampel_count' => 42,
                        'permintaan_sampel_avg' => 10.0,
                        'sampel_hasil_count' => 40,
                        'sampel_hasil_avg' => 25.5,
                        'permintaan_hasil_count' => 40,
                        'permintaan_hasil_avg' => 35.5,
                    ]]);
                });
            });

            $result = app(QualityReport::class)->get($report, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));

            $this->assertSame(42, $result['summary']['Jumlah Antrian']);
            $this->assertGreaterThan(0, $result['summary']['Rata-rata Waktu Dilayani (Menit)']);
            $this->assertSame('duration', $result['summary_formats']['Rata-rata Waktu Dilayani (Menit)']);
            $this->assertArrayHasKey('jumlah_antrian', $result['sections'][0]['columns']);
            $this->assertArrayHasKey('rata_rata', $result['sections'][0]['columns']);

            $this->forgetMock(ReadOnlySimrs::class);
        }
    }

    public function test_inpatient_cost_includes_queue_and_average_service_time_with_scoped_subqueries(): void
    {
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->once()->andReturnUsing(function (string $query): Collection {
                $this->assertStringContainsString('WHERE no_rawat = ki.no_rawat', $query);
                $this->assertStringNotContainsString('GROUP BY no_rawat', $query);

                return collect([
                    (object) ['no_rawat' => '1', 'no_rkm_medis' => '01', 'nm_pasien' => 'Pasien A', 'bangsal' => 'Melati', 'kamar' => 'K1 - Melati', 'diagnosa_awal' => 'A', 'kd_penyakit' => 'A01', 'tarif' => 5000000, 'waktu_dilayani' => 30.0, 'total' => 2000000, 'deposit' => 500000],
                    (object) ['no_rawat' => '2', 'no_rkm_medis' => '02', 'nm_pasien' => 'Pasien B', 'bangsal' => 'Melati', 'kamar' => 'K2 - Melati', 'diagnosa_awal' => 'B', 'kd_penyakit' => 'B01', 'tarif' => 5000000, 'waktu_dilayani' => 50.0, 'total' => 3000000, 'deposit' => 500000],
                ]);
            });
        });

        $result = app(QualityReport::class)->get('perkiraan-biaya-ranap', CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));

        $this->assertSame(2, $result['summary']['Jumlah Antrian']);
        $this->assertSame(40.0, $result['summary']['Rata-rata Waktu Dilayani (Menit)']);
        $this->assertSame(5000000.0, $result['summary']['Total Estimasi Biaya']);
        $this->assertSame('Rekap Antrian & Waktu Dilayani per Bangsal', $result['sections'][0]['title']);
        $this->assertArrayHasKey('jumlah_antrian', $result['sections'][0]['columns']);
        $this->assertArrayHasKey('rata_rata', $result['sections'][0]['columns']);
    }
}
