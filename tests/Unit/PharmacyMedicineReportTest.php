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
                $this->assertStringContainsString('r.no_rawat >= ? AND r.no_rawat < ?', $query);
                $this->assertStringContainsString('d.status', $query);
                $this->assertStringNotContainsString('AS jumlah_d.status', $query);
                $this->assertSame(['2026/10/31/', '2026/12/02/', '2026-11-01', '2026-12-01'], $bindings);

                return true;
            })->andReturn($this->rows()->where('status', 'Ralan')->values());
        });

        $result = app(PharmacyReport::class)->get('obat-per-poli', CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));

        $this->assertSame(1, $result['summary']['Jumlah item-unit']);
        $this->assertSame(2.0, $result['summary']['Total Obat Keluar']);
        $this->assertSame(2.0, (float) $result['sections'][0]['rows']->first()->jumlah);
        $this->assertSame(20000.0, (float) $result['sections'][0]['rows']->first()->total);
        $this->assertArrayHasKey('nama_brng', $result['sections'][0]['columns']);
        $this->assertArrayHasKey('jumlah', $result['sections'][0]['columns']);
    }

    public function test_medicine_by_doctor_reads_inpatient_usage_from_stok_obat_pasien_and_combines_all_sections(): void
    {
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->twice()->andReturnUsing(function (string $query): Collection {
                if (str_contains($query, 'FROM stok_obat_pasien')) {
                    $this->assertStringContainsString('SUM(sop.jumlah)', $query);
                    $this->assertStringContainsString('sop.tanggal >= ?', $query);

                    return $this->rows()->where('status', 'Ranap')->values();
                }

                $this->assertStringContainsString("AND d.status = 'Ralan'", $query);

                return $this->rows()->where('status', 'Ralan')->values();
            });
        });

        $result = app(PharmacyReport::class)->get('obat-per-dokter', CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));

        $this->assertSame(['Obat per dokter - Semua', 'Obat per dokter - Rawat Jalan', 'Obat per dokter - Rawat Inap'], collect($result['sections'])->pluck('title')->all());
        $this->assertSame(5.0, (float) $result['sections'][0]['rows']->first()->jumlah);
        $this->assertSame(2.0, (float) $result['sections'][1]['rows']->first()->jumlah);
        $this->assertSame(3.0, (float) $result['sections'][2]['rows']->first()->jumlah);
        $this->assertSame(5.0, $result['summary']['Total Obat Keluar']);
    }

    public function test_medicine_usage_exposes_outgoing_quantity_in_every_chart_section(): void
    {
        $this->mock(ReadOnlySimrs::class, fn (MockInterface $mock) => $mock->shouldReceive('select')->once()->andReturn(collect([
            (object) ['kode_brng' => 'OB1', 'nama_brng' => 'Paracetamol', 'satuan' => 'TAB', 'jenis' => 'Obat', 'golongan' => 'Bebas', 'kategori' => 'Generik', 'jumlah' => 120, 'total' => 240000],
            (object) ['kode_brng' => 'OB2', 'nama_brng' => 'Amoxicillin', 'satuan' => 'CAP', 'jenis' => 'Antibiotik', 'golongan' => 'Keras', 'kategori' => 'Generik', 'jumlah' => 60, 'total' => 300000],
        ])));

        $result = app(PharmacyReport::class)->get('pemberian-obat', CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));

        $this->assertSame(180.0, $result['summary']['Total kuantitas']);
        $this->assertSame(540000.0, $result['summary']['Total nilai']);
        $this->assertCount(6, $result['sections']);

        foreach ($result['sections'] as $section) {
            $this->assertArrayHasKey('jumlah', $section['columns'], "Section {$section['title']} harus memiliki kolom jumlah keluar.");
            $this->assertGreaterThan(0, collect($section['rows'])->sum('jumlah'));
        }
    }

    private function rows(): Collection
    {
        return collect([
            (object) ['kode' => 'D1', 'unit' => 'Unit A', 'kode_brng' => 'OB1', 'nama_brng' => 'Obat A', 'satuan' => 'TAB', 'status' => 'Ralan', 'jumlah' => 2, 'biaya_obat' => 18000, 'embalase' => 1000, 'tuslah' => 1000, 'total' => 20000],
            (object) ['kode' => 'D1', 'unit' => 'Unit A', 'kode_brng' => 'OB1', 'nama_brng' => 'Obat A', 'satuan' => 'TAB', 'status' => 'Ranap', 'jumlah' => 3, 'biaya_obat' => 27000, 'embalase' => 1500, 'tuslah' => 1500, 'total' => 30000],
        ]);
    }
}
