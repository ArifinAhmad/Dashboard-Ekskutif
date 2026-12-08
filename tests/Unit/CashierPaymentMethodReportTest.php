<?php

namespace Tests\Unit;

use App\Services\Simrs\CashierReport;
use App\Services\Simrs\ReadOnlySimrs;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Mockery\MockInterface;
use Tests\TestCase;

class CashierPaymentMethodReportTest extends TestCase
{
    public function test_dashboard_pendapatan_excludes_bpjs_and_returns_methods_and_trend(): void
    {
        $queries = [];
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock) use (&$queries): void {
            $mock->shouldReceive('select')->twice()->andReturnUsing(function (string $query, array $bindings) use (&$queries): Collection {
                $queries[] = [$query, $bindings];

                if (str_contains($query, 'pj.png_jawab AS cara_bayar')) {
                    return collect([
                        (object) ['kode' => 'UMU', 'cara_bayar' => 'UMUM', 'rawat_jalan' => 100000, 'rawat_inap' => 50000, 'transaksi' => 4, 'total' => 150000],
                        (object) ['kode' => 'ASR', 'cara_bayar' => 'ASURANSI SWASTA', 'rawat_jalan' => 40000, 'rawat_inap' => 60000, 'transaksi' => 2, 'total' => 100000],
                    ]);
                }

                return collect([
                    (object) ['periode' => '01-11-2026', 'rawat_jalan' => 80000, 'rawat_inap' => 60000, 'total' => 140000],
                    (object) ['periode' => '02-11-2026', 'rawat_jalan' => 60000, 'rawat_inap' => 50000, 'total' => 110000],
                ]);
            });
        });

        $result = app(CashierReport::class)->get('dashboard-pendapatan', CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-02'));

        $this->assertSame(250000.0, $result['summary']['Total Pendapatan Non-BPJS']);
        $this->assertSame(140000.0, $result['summary']['Pendapatan Rawat Jalan']);
        $this->assertSame(110000.0, $result['summary']['Pendapatan Rawat Inap']);
        $this->assertSame(2, $result['summary']['Jumlah Cara Bayar']);
        $this->assertSame('currency', $result['summary_formats']['Total Pendapatan Non-BPJS']);
        $this->assertSame('number', $result['summary_formats']['Jumlah Cara Bayar']);
        $this->assertCount(2, $result['sections']);
        $this->assertSame('Pendapatan & Pembayaran Per Cara Bayar (Non-BPJS)', $result['sections'][0]['title']);
        $this->assertSame('Tren Pendapatan Non-BPJS Harian', $result['sections'][1]['title']);

        foreach ($queries as [$query, $bindings]) {
            $this->assertStringContainsString("NOT LIKE '%BPJS%'", $query);
            $this->assertStringContainsString("NOT LIKE '%JKN%'", $query);
            $this->assertStringContainsString("NOT LIKE 'BPJ%'", $query);
            $this->assertStringContainsString('detail_nota_jalan', $query);
            $this->assertStringContainsString('detail_nota_inap', $query);
            $this->assertStringNotContainsString('akun_bayar', $query);
            $this->assertStringNotContainsString('tagihan_sadewa', $query);
            $this->assertCount(4, $bindings);
        }
    }

    public function test_dashboard_pendapatan_uses_monthly_trend_buckets_for_wide_ranges(): void
    {
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->twice()->andReturnUsing(function (string $query): Collection {
                if (str_contains($query, 'DATE_FORMAT')) {
                    $this->assertStringContainsString('%Y-%m', $query);
                    $this->assertStringContainsString('%m-%Y', $query);
                }

                return collect();
            });
        });

        $result = app(CashierReport::class)->get('dashboard-pendapatan', CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-06-30'));

        $this->assertSame('Tren Pendapatan Non-BPJS Bulanan', $result['sections'][1]['title']);
    }
}
