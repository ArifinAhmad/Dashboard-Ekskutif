<?php

namespace Tests\Unit;

use App\Services\Simrs\ReadOnlySimrs;
use App\Services\Simrs\ServiceVolumeReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Mockery\MockInterface;
use Tests\TestCase;

class ServiceDemographicReportTest extends TestCase
{
    public function test_outpatient_demographics_use_unique_visits_event_age_and_non_cancelled_outpatient_scope(): void
    {
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->times(19)->andReturnUsing(function (string $query): Collection {
                if (str_contains($query, 'Kelompok Umur') || str_contains($query, 'TIMESTAMPDIFF')) {
                    $this->assertStringContainsString("r.status_lanjut='Ralan'", $query);
                    $this->assertStringContainsString("r.stts<>'Batal'", $query);
                    $this->assertStringContainsString('COUNT(DISTINCT r.no_rawat)', $query);
                    $this->assertStringContainsString('r.tgl_registrasi', $query);
                }
                if (str_contains($query, "status_poli = 'Baru'")) {
                    return collect([(object) ['poli' => 'Umum', 'baru' => 1, 'lama' => 1, 'total' => 2]]);
                }
                if (str_contains($query, "p.jk = 'L'")) {
                    return collect([(object) ['poli' => 'Umum', 'laki_laki' => 1, 'perempuan' => 1, 'total' => 2]]);
                }

                if (str_contains($query, 'LEFT JOIN kabupaten')) {
                    $this->assertStringNotContainsString('LIMIT 15', $query);

                    return collect([
                        (object) ['label' => 'Mataram', 'total' => 5],
                        (object) ['label' => 'Kota Mataram', 'total' => 7],
                        (object) ['label' => 'lotim', 'total' => 4],
                        (object) ['label' => 'Lombok Timur', 'total' => 6],
                    ]);
                }

                return collect([(object) ['label' => 'Data', 'total' => 2]]);
            });
        });
        $result = app(ServiceVolumeReport::class)->get('rawat-jalan', CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));
        $this->assertContains('Geografis Pasien Rawat Jalan', collect($result['sections'])->pluck('title'));

        $geographySection = collect($result['sections'])->firstWhere('title', 'Geografis Pasien Rawat Jalan');
        $this->assertSame([
            'Kota Mataram' => 12,
            'Lombok Timur' => 10,
        ], collect($geographySection['rows'])->pluck('total', 'label')->all());
    }

    public function test_inpatient_demographics_use_first_admission_and_configured_igd_ward_exclusion(): void
    {
        config(['simrs.igd_ward_codes' => ['IGD', 'IGDP']]);
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->times(22)->andReturnUsing(function (string $query): Collection {
                if (str_contains($query, 'first_stay')) {
                    $this->assertStringContainsString('MIN(TIMESTAMP(tgl_masuk,jam_masuk))', $query);
                    $this->assertStringContainsString("bg.kd_bangsal NOT IN ('IGD','IGDP')", $query);
                    $this->assertStringContainsString('COUNT(DISTINCT ki.no_rawat)', $query);
                    $this->assertLessThan(strpos($query, ' WHERE first_stay'), strpos($query, 'LEFT JOIN kabupaten'));
                }
                if (str_contains($query, 'COUNT(k.kd_kamar) AS total')) {
                    $this->assertStringContainsString("b.kd_bangsal NOT IN ('IGD','IGDP')", $query);
                }
                if (str_contains($query, ' AS baru')) {
                    return collect([(object) ['label' => '01-11-2026', 'total' => 2, 'baru' => 1, 'lama' => 1]]);
                }

                if (str_contains($query, 'k.nm_kab')) {
                    return collect([
                        (object) ['label' => 'Lobar', 'total' => 3],
                        (object) ['label' => 'Kab. Lombok Barat', 'total' => 5],
                    ]);
                }

                return collect([(object) ['label' => 'Data', 'total' => 2, 'jenis_kelamin' => 'L']]);
            });
        });
        $result = app(ServiceVolumeReport::class)->get('rawat-inap', CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));
        $this->assertContains('Geografis Pasien Rawat Inap', collect($result['sections'])->pluck('title'));

        $geographySection = collect($result['sections'])->firstWhere('title', 'Geografis Pasien Rawat Inap');
        $this->assertSame(['Lombok Barat' => 8], collect($geographySection['rows'])->pluck('total', 'label')->all());
    }
}
