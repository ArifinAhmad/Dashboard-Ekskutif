<?php

namespace Tests\Unit;

use App\Services\Simrs\ReadOnlySimrs;
use App\Services\Simrs\ServiceVolumeReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Mockery\MockInterface;
use Tests\TestCase;

class OutpatientGeneralRevenueTest extends TestCase
{
    public function test_general_revenue_uses_configured_payer_and_service_dates(): void
    {
        config(['simrs.general_payer_codes' => ['A09']]);
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->times(9)->andReturnUsing(function (string $query, array $bindings = []): Collection {
                if (str_contains($query, "'Tindakan Dokter'")) {
                    $this->assertStringContainsString('r.kd_pj IN (?)', $query);
                    $this->assertStringContainsString('x.tgl_perawatan>=?', $query);
                    $this->assertStringContainsString("x.status='Ralan'", $query);
                    $this->assertCount(18, $bindings);

                    return collect([(object) ['komponen' => 'Tindakan Dokter', 'total' => '125000.00']]);
                }
                if (str_contains($query, 'stts_group')) {
                    return collect([(object) [
                        'tgl' => '2026-11-01', 'tgl_label' => '01-11-2026', 'stts_group' => 'Terlayani',
                        'poli' => 'Umum', 'dokter' => 'dr. Andi', 'cara_bayar' => 'UMUM',
                        'baru' => 1, 'lama' => 1, 'total' => 2,
                    ]]);
                }
                if (str_contains($query, 'age_group')) {
                    return collect([
                        (object) ['poli' => 'Umum', 'jk' => 'L', 'age_group' => '18-59 Tahun', 'education' => 'S1', 'occupation' => 'Pegawai', 'kabupaten' => 'Kota Mataram', 'total' => 1],
                        (object) ['poli' => 'Umum', 'jk' => 'P', 'age_group' => '18-59 Tahun', 'education' => 'S1', 'occupation' => 'Pegawai', 'kabupaten' => 'Kota Mataram', 'total' => 1],
                    ]);
                }

                return collect([(object) ['label' => 'Data', 'total' => 2]]);
            });
        });

        $result = app(ServiceVolumeReport::class)->get('rawat-jalan', CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));
        $this->assertSame(125000.0, $result['summary']['Estimasi pendapatan pasien umum']);
    }
}
