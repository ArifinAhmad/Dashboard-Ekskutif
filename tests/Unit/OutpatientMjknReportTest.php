<?php

namespace Tests\Unit;

use App\Services\Simrs\ReadOnlySimrs;
use App\Services\Simrs\ServiceVolumeReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class OutpatientMjknReportTest extends TestCase
{
    public function test_outpatient_report_computes_mjkn_usage_and_bridging_task_ids(): void
    {
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->times(9)->andReturnUsing(function (string $query): Collection {
                if (str_contains($query, 'referensi_mobilejkn_bpjs_taskid')) {
                    return collect([
                        (object) ['task_id' => '3', 'total' => 12, 'mjkn' => 8, 'non_mjkn' => 4],
                        (object) ['task_id' => '4', 'total' => 10, 'mjkn' => 7, 'non_mjkn' => 3],
                        (object) ['task_id' => '7', 'total' => 9, 'mjkn' => 6, 'non_mjkn' => 3],
                        (object) ['task_id' => '99', 'total' => 2, 'mjkn' => 2, 'non_mjkn' => 0],
                    ]);
                }
                if (str_contains($query, 'referensi_mobilejkn_bpjs')) {
                    return collect([
                        (object) ['poli' => 'Poli Penyakit Dalam', 'status' => 'Checkin', 'jenis_kunjungan' => '3 (Kontrol)', 'total' => 8],
                        (object) ['poli' => 'Poli Penyakit Dalam', 'status' => 'Batal', 'jenis_kunjungan' => '3 (Kontrol)', 'total' => 2],
                        (object) ['poli' => 'Poli Anak', 'status' => 'Belum', 'jenis_kunjungan' => '1 (Rujukan FKTP)', 'total' => 3],
                    ]);
                }
                if (str_contains($query, 'stts_group')) {
                    return collect([(object) [
                        'tgl' => '2026-11-01', 'tgl_label' => '01-11-2026', 'stts_group' => 'Terlayani',
                        'poli' => 'Poli Penyakit Dalam', 'dokter' => 'dr. Budi', 'cara_bayar' => 'BPJS',
                        'baru' => 5, 'lama' => 15, 'total' => 20,
                    ]]);
                }
                if (str_contains($query, 'age_group')) {
                    return collect([
                        (object) ['poli' => 'Poli Penyakit Dalam', 'jk' => 'L', 'age_group' => '18-59 Tahun', 'education' => 'S1', 'occupation' => 'Pegawai', 'kabupaten' => 'Kota Mataram', 'total' => 9],
                        (object) ['poli' => 'Poli Penyakit Dalam', 'jk' => 'P', 'age_group' => '18-59 Tahun', 'education' => 'S1', 'occupation' => 'Pegawai', 'kabupaten' => 'Kota Mataram', 'total' => 11],
                    ]);
                }

                return collect([(object) ['label' => 'Data', 'total' => 20]]);
            });
        });

        $result = app(ServiceVolumeReport::class)->get('rawat-jalan', CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));

        $this->assertSame(13, $result['mjkn']['totalBooking']);
        $this->assertSame(8, $result['mjkn']['checkin']);
        $this->assertSame(3, $result['mjkn']['belum']);
        $this->assertSame(2, $result['mjkn']['batal']);
        $this->assertSame(40.0, $result['mjkn']['adoptionRate']);
        $this->assertSame(12, $result['mjkn']['taskCoverage']);
        $this->assertSame(9, $result['mjkn']['taskCompleted']);
        $this->assertCount(8, $result['mjkn']['taskIds']);

        $taskSection = collect($result['sections'])->firstWhere('title', 'Task ID Bridging Antrian Online (BPJS)');
        $this->assertNotNull($taskSection);
        $this->assertCount(4, $taskSection['rows']);
    }

    public function test_outpatient_report_degrades_gracefully_when_mjkn_tables_are_unavailable(): void
    {
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->times(9)->andReturnUsing(function (string $query): Collection {
                if (str_contains($query, 'referensi_mobilejkn_bpjs')) {
                    throw new RuntimeException('Table referensi_mobilejkn_bpjs does not exist');
                }
                if (str_contains($query, 'stts_group')) {
                    return collect([(object) [
                        'tgl' => '2026-11-01', 'tgl_label' => '01-11-2026', 'stts_group' => 'Terlayani',
                        'poli' => 'Poli Umum', 'dokter' => 'dr. Andi', 'cara_bayar' => 'BPJS',
                        'baru' => 1, 'lama' => 1, 'total' => 2,
                    ]]);
                }
                if (str_contains($query, 'age_group')) {
                    return collect([
                        (object) ['poli' => 'Poli Umum', 'jk' => 'L', 'age_group' => '18-59 Tahun', 'education' => 'S1', 'occupation' => 'Pegawai', 'kabupaten' => 'Kota Mataram', 'total' => 1],
                        (object) ['poli' => 'Poli Umum', 'jk' => 'P', 'age_group' => '18-59 Tahun', 'education' => 'S1', 'occupation' => 'Pegawai', 'kabupaten' => 'Kota Mataram', 'total' => 1],
                    ]);
                }

                return collect([(object) ['label' => 'Data', 'total' => 2]]);
            });
        });

        $result = app(ServiceVolumeReport::class)->get('rawat-jalan', CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));

        $this->assertSame(0, $result['mjkn']['totalBooking']);
        $this->assertSame(0, $result['mjkn']['taskCoverage']);
        $this->assertContains('Penggunaan Mobile JKN (MJKN) Rawat Jalan', collect($result['sections'])->pluck('title'));
    }
}
