<?php

namespace Tests\Unit;

use App\Services\Simrs\PharmacyReport;
use App\Services\Simrs\ReadOnlySimrs;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Mockery\MockInterface;
use Tests\TestCase;

class PharmacyStockDetailTest extends TestCase
{
    public function test_stock_report_includes_location_stock_and_asset_value(): void
    {
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->once()->withArgs(function (string $query): bool {
                $this->assertStringContainsString('st.kd_bangsal', $query);
                $this->assertStringContainsString('bg.nm_bangsal', $query);
                $this->assertStringContainsString('nilai_aset', $query);

                return true;
            })->andReturn(collect([(object) ['kode_brng' => 'OB1', 'nama_brng' => 'Obat A', 'harga' => 1000, 'satuan' => 'TAB', 'jenis' => 'Obat', 'kategori' => 'Generik', 'golongan' => 'Bebas', 'kd_bangsal' => 'D01', 'lokasi' => 'Depo Rawat Jalan', 'stok' => 10, 'nilai_aset' => 10000]]));
        });
        $result = app(PharmacyReport::class)->get('sisa-stok', CarbonImmutable::today(), CarbonImmutable::today());
        $this->assertSame(1, $result['summary']['Jumlah lokasi']);
        $this->assertArrayHasKey('lokasi', $result['sections'][0]['columns']);
    }

    public function test_expiry_report_includes_location_and_remaining_days(): void
    {
        $this->mock(ReadOnlySimrs::class, fn (MockInterface $mock) => $mock->shouldReceive('select')->once()->andReturn(new Collection));
        $result = app(PharmacyReport::class)->get('kedaluwarsa', CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));
        $this->assertArrayHasKey('lokasi', $result['sections'][0]['columns']);
        $this->assertArrayHasKey('sisa_hari', $result['sections'][0]['columns']);
    }
}
