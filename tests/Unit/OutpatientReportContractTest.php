<?php

namespace Tests\Unit;

use App\Services\Simrs\ReadOnlySimrs;
use App\Services\Simrs\ServiceVolumeReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Mockery\MockInterface;
use Tests\TestCase;

class OutpatientReportContractTest extends TestCase
{
    public function test_outpatient_report_contains_all_legacy_sections(): void
    {
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->times(9)->andReturnUsing(function (string $query): Collection {
                if (str_contains($query, 'referensi_mobilejkn_bpjs_taskid')) {
                    return collect([(object) ['task_id' => '3', 'total' => 6, 'mjkn' => 4, 'non_mjkn' => 2]]);
                }
                if (str_contains($query, 'referensi_mobilejkn_bpjs')) {
                    return collect([(object) ['poli' => 'Poli Umum', 'status' => 'Checkin', 'jenis_kunjungan' => '1 (Rujukan FKTP)', 'total' => 4]]);
                }
                if (str_contains($query, 'stts_group')) {
                    return collect([(object) [
                        'tgl' => '2026-09-23', 'tgl_label' => '23-09-2026', 'stts_group' => 'Terlayani',
                        'poli' => 'Poli Umum', 'dokter' => 'dr. Andi', 'cara_bayar' => 'BPJS',
                        'baru' => 3, 'lama' => 5, 'total' => 8,
                    ]]);
                }
                if (str_contains($query, 'age_group')) {
                    return collect([
                        (object) ['poli' => 'Poli Umum', 'jk' => 'L', 'age_group' => '18-59 Tahun', 'education' => 'S1', 'occupation' => 'Pegawai', 'kabupaten' => 'Kota Mataram', 'total' => 4],
                        (object) ['poli' => 'Poli Umum', 'jk' => 'P', 'age_group' => '18-59 Tahun', 'education' => 'S1', 'occupation' => 'Pegawai', 'kabupaten' => 'Kota Mataram', 'total' => 4],
                    ]);
                }

                return collect([(object) ['label' => 'Data', 'total' => 8]]);
            });
        });

        $result = app(ServiceVolumeReport::class)->get('rawat-jalan', CarbonImmutable::parse('2026-09-23'), CarbonImmutable::parse('2026-09-23'));
        $titles = collect($result['sections'])->pluck('title');

        $this->assertEquals([
            'Pelayanan Per Cara Bayar',
            'Pelayanan Per Dokter',
            'Pelayanan Per Poli',
            'Pelayanan Per Perujuk',
            'Pelayanan Per Tanggal',
            'Pelayanan Per Minggu',
            'Pelayanan Per Bulan',
            'Pelayanan Per Dokter Poli',
            'Pelayanan Pasien Baru & Lama Per Poli',
            'Pelayanan Pasien Laki & Perempuan Per Poli',
            'Pelayanan Per Cara Bayar Per Poli',
            'Status Pelayanan Pasien',
            '10 Penyakit Terbanyak Rawat Jalan',
            '10 Prosedur ICD-9 Terbanyak Rawat Jalan',
            '10 Tindakan Billing Terbanyak Rawat Jalan',
            'Estimasi Pendapatan Rawat Jalan Pasien Umum',
            'Kelompok Umur Pasien Rawat Jalan',
            'Pendidikan Pasien Rawat Jalan',
            'Pekerjaan Pasien Rawat Jalan',
            'Geografis Pasien Rawat Jalan',
            'Penggunaan Mobile JKN (MJKN) Rawat Jalan',
            'Penggunaan MJKN Per Poliklinik',
            'Task ID Bridging Antrian Online (BPJS)',
        ], $titles->all());
        $this->assertSame(3, $result['summary']['Pasien baru']);
        $this->assertSame(5, $result['summary']['Pasien lama']);
        $this->assertSame(4, $result['summary']['Pasien laki-laki']);
        $this->assertSame(4, $result['summary']['Pasien perempuan']);
        $this->assertArrayNotHasKey('Terlayani', $result['summary']);
    }
}
