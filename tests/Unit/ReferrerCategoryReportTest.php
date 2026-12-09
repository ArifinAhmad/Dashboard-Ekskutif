<?php

namespace Tests\Unit;

use App\Services\Simrs\ReadOnlySimrs;
use App\Services\Simrs\ServiceVolumeReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Mockery\MockInterface;
use Tests\TestCase;

class ReferrerCategoryReportTest extends TestCase
{
    public function test_outpatient_referrers_are_grouped_into_facility_categories(): void
    {
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->times(9)->andReturnUsing(function (string $query): Collection {
                if (str_contains($query, "THEN 'Rumah Sakit'")) {
                    $this->assertStringContainsString("THEN 'Dokter Praktek'", $query);
                    $this->assertStringContainsString("THEN 'Klinik'", $query);
                    $this->assertStringContainsString("THEN 'Puskesmas'", $query);
                    $this->assertStringContainsString('kota[[:space:]]*mataram|mataram', $query);
                    $this->assertStringContainsString('lombok[[:space:]]*barat|lobar', $query);
                    $this->assertStringContainsString('dokter|drg|dr|praktek|praktik|klinik[[:space:]]*pribadi', $query);
                    $this->assertLessThan(strpos($query, "THEN 'Klinik'"), strpos($query, "THEN 'Dokter Praktek'"));
                    $this->assertStringContainsString('rumah[[:space:]]*sakit|rumkit|rsud|rsup|rsi|rsia|rs', $query);
                    $this->assertStringContainsString('COUNT(DISTINCT r.no_rawat)', $query);
                    $this->assertStringContainsString("WHEN rm.no_rawat IS NULL THEN 'Datang Sendiri'", $query);
                    $this->assertStringContainsString('LEFT JOIN rujuk_masuk', $query);

                    return collect([
                        (object) ['label' => 'Puskesmas', 'total' => 21],
                        (object) ['label' => 'Dokter Praktek', 'total' => 7],
                        (object) ['label' => 'Klinik', 'total' => 12],
                        (object) ['label' => 'Rumah Sakit', 'total' => 8],
                        (object) ['label' => 'Lainnya', 'total' => 3],
                        (object) ['label' => 'Datang Sendiri', 'total' => 10],
                    ]);
                }
                if (str_contains($query, 'stts_group')) {
                    return collect([(object) [
                        'tgl' => '2026-11-01', 'tgl_label' => '01-11-2026', 'stts_group' => 'Terlayani',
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

        $result = app(ServiceVolumeReport::class)->get('rawat-jalan', CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));
        $section = collect($result['sections'])->firstWhere('title', 'Pelayanan Per Perujuk');

        $this->assertSame(['Puskesmas', 'Dokter Praktek', 'Klinik', 'Rumah Sakit', 'Lainnya', 'Datang Sendiri'], collect($section['rows'])->pluck('label')->all());
        $this->assertSame(61, $result['summary']['Pasien rujukan']);
    }
}
