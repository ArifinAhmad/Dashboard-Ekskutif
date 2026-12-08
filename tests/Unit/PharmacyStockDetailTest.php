<?php

namespace Tests\Unit;

use App\Services\Simrs\PharmacyReport;
use App\Services\Simrs\ReadOnlySimrs;
use Carbon\CarbonImmutable;
use Mockery\MockInterface;
use Tests\TestCase;

class PharmacyStockDetailTest extends TestCase
{
    public function test_stock_report_consolidates_duplicate_depots_and_returns_accurate_totals(): void
    {
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->once()->withArgs(function (string $query): bool {
                $this->assertStringContainsString('st.kd_bangsal', $query);
                $this->assertStringContainsString('bg.nm_bangsal', $query);
                $this->assertStringContainsString('nilai_aset', $query);
                $this->assertStringContainsString('HAVING SUM(st.stok) > 0', $query);

                return true;
            })->andReturn(collect([
                (object) ['kode_brng' => 'OB1', 'nama_brng' => 'Obat A', 'harga' => 1000, 'satuan' => 'TAB', 'jenis' => 'Obat', 'kategori' => 'Generik', 'golongan' => 'Bebas', 'kd_bangsal' => 'D01', 'lokasi' => 'Depo Rawat Jalan', 'stok' => 10, 'nilai_aset' => 10000],
                (object) ['kode_brng' => 'OB2', 'nama_brng' => 'Obat B', 'harga' => 2000, 'satuan' => 'TAB', 'jenis' => 'Obat', 'kategori' => 'Generik', 'golongan' => 'Bebas', 'kd_bangsal' => 'D02', 'lokasi' => 'depo rawat jalan ', 'stok' => 5, 'nilai_aset' => 10000],
                (object) ['kode_brng' => 'OB1', 'nama_brng' => 'Obat A', 'harga' => 1000, 'satuan' => 'TAB', 'jenis' => 'Obat', 'kategori' => 'Generik', 'golongan' => 'Bebas', 'kd_bangsal' => 'D03', 'lokasi' => 'Gudang Farmasi', 'stok' => 20, 'nilai_aset' => 20000],
            ]));
        });

        $result = app(PharmacyReport::class)->get('sisa-stok', CarbonImmutable::today(), CarbonImmutable::today());

        $this->assertSame(2, $result['summary']['Jumlah Depo']);
        $this->assertSame(2, $result['summary']['Jumlah Item Aktif']);
        $this->assertSame(35.0, $result['summary']['Total Stok']);
        $this->assertSame(40000.0, $result['summary']['Total Nilai Aset']);
        $this->assertSame('number', $result['summary_formats']['Total Stok']);
        $this->assertSame('currency', $result['summary_formats']['Total Nilai Aset']);
        $this->assertSame('Rekap Sisa Stok & Nilai Aset per Depo', $result['sections'][0]['title']);
        $this->assertCount(2, $result['sections'][0]['rows']);
        $this->assertArrayHasKey('lokasi', $result['sections'][0]['columns']);
        $this->assertSame(['Depo Rawat Jalan', 'Gudang Farmasi'], $result['sections'][0]['rows']->pluck('lokasi')->sort()->values()->all());
    }

    public function test_defecta_report_includes_current_stock_minimum_deficit_and_status(): void
    {
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->once()->andReturn(collect([
                (object) ['kode_brng' => 'OB1', 'nama_brng' => 'Obat Habis', 'satuan' => 'TAB', 'jenis' => 'Obat', 'minimal' => 50, 'saat_ini' => 0, 'kekurangan' => 50, 'status_stok' => 'Stok Habis', 'lokasi' => 'Tidak ada stok di depo aktif'],
                (object) ['kode_brng' => 'OB2', 'nama_brng' => 'Obat Menipis', 'satuan' => 'BOX', 'jenis' => 'Alkes', 'minimal' => 20, 'saat_ini' => 5, 'kekurangan' => 15, 'status_stok' => 'Di Bawah Minimal', 'lokasi' => 'Depo IGD (5)'],
            ]));
        });

        $result = app(PharmacyReport::class)->get('darurat-stok', CarbonImmutable::today(), CarbonImmutable::today());

        $this->assertSame(2, $result['summary']['Item Darurat Stok']);
        $this->assertSame(1, $result['summary']['Stok Habis (0)']);
        $this->assertSame(1, $result['summary']['Di Bawah Minimal']);
        $this->assertSame(65.0, $result['summary']['Total Kekurangan']);
        $this->assertArrayHasKey('saat_ini', $result['sections'][0]['columns']);
        $this->assertArrayHasKey('minimal', $result['sections'][0]['columns']);
        $this->assertArrayHasKey('kekurangan', $result['sections'][0]['columns']);
        $this->assertArrayHasKey('status_stok', $result['sections'][0]['columns']);
    }

    public function test_expiry_report_prioritizes_medicine_code_and_name_with_detail_columns(): void
    {
        $this->mock(ReadOnlySimrs::class, fn (MockInterface $mock) => $mock->shouldReceive('select')->once()->andReturn(collect([
            (object) ['no_batch' => 'B001', 'kode_brng' => 'OB1', 'nama_brng' => 'Paracetamol', 'satuan' => 'TAB', 'tgl_beli' => '2026-01-01', 'tgl_kadaluarsa' => '2026-12-20', 'sisa_hari' => 12, 'asal' => 'Supplier A', 'no_faktur' => 'F01', 'dasar' => 500, 'jumlahbeli' => 100, 'sisa' => 25, 'lokasi' => 'Depo Ralan'],
        ])));
        $result = app(PharmacyReport::class)->get('kedaluwarsa', CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));
        $columnKeys = array_keys($result['sections'][0]['columns']);

        $this->assertSame(['kode_brng', 'nama_brng', 'no_batch'], array_slice($columnKeys, 0, 3));
        $this->assertSame(1, $result['summary']['Item obat terdampak']);
        $this->assertSame(25.0, $result['summary']['Sisa kuantitas']);
        $this->assertArrayHasKey('lokasi', $result['sections'][0]['columns']);
        $this->assertArrayHasKey('sisa_hari', $result['sections'][0]['columns']);
    }
}
