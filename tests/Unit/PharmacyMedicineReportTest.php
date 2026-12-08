<?php

namespace Tests\Unit;

use App\Services\Simrs\PharmacyReport;
use App\Services\Simrs\ReadOnlySimrs;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Mockery\MockInterface;
use Tests\TestCase;

class PharmacyMedicineReportTest extends TestCase
{
    public function test_medicine_by_clinic_uses_valid_status_query_and_aggregates_rows(): void
    {
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->once()->withArgs(function (string $query, array $bindings): bool {
                $this->assertStringContainsString("AND d.status = 'Ralan'", $query);
                $this->assertStringContainsString('d.status', $query);
                $this->assertStringNotContainsString('AS jumlah_d.status', $query);
                $this->assertSame(['2026-11-01', '2026-12-01'], $bindings);

                return true;
            })->andReturn($this->rows()->where('status', 'Ralan')->values());
        });

        $result = app(PharmacyReport::class)->get('obat-per-poli', CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));

        $this->assertSame(1, $result['summary']['Jumlah item-unit']);
        $this->assertSame(2.0, (float) $result['sections'][0]['rows']->first()->jumlah);
        $this->assertSame(20000.0, (float) $result['sections'][0]['rows']->first()->total);
    }

    public function test_medicine_by_doctor_builds_all_outpatient_and_inpatient_sections_without_mutating_rows(): void
    {
        $this->mock(ReadOnlySimrs::class, fn (MockInterface $mock) => $mock->shouldReceive('select')->once()->andReturn($this->rows()));

        $result = app(PharmacyReport::class)->get('obat-per-dokter', CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));

        $this->assertSame(['Obat per dokter - Semua', 'Obat per dokter - Rawat Jalan', 'Obat per dokter - Rawat Inap'], collect($result['sections'])->pluck('title')->all());
        $this->assertSame(5.0, (float) $result['sections'][0]['rows']->first()->jumlah);
        $this->assertSame(2.0, (float) $result['sections'][1]['rows']->first()->jumlah);
        $this->assertSame(3.0, (float) $result['sections'][2]['rows']->first()->jumlah);
    }

    private function rows(): Collection
    {
        return collect([
            (object) ['kode' => 'D1', 'unit' => 'Unit A', 'kode_brng' => 'OB1', 'nama_brng' => 'Obat A', 'status' => 'Ralan', 'jumlah' => 2, 'biaya_obat' => 18000, 'embalase' => 1000, 'tuslah' => 1000, 'total' => 20000],
            (object) ['kode' => 'D1', 'unit' => 'Unit A', 'kode_brng' => 'OB1', 'nama_brng' => 'Obat A', 'status' => 'Ranap', 'jumlah' => 3, 'biaya_obat' => 27000, 'embalase' => 1500, 'tuslah' => 1500, 'total' => 30000],
        ]);
    }
}
