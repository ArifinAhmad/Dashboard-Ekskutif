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
    public function test_payment_method_report_groups_payment_sources_without_coa_join(): void
    {
        $queries = [];
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock) use (&$queries): void {
            $mock->shouldReceive('select')->once()->andReturnUsing(function (string $query, array $bindings) use (&$queries): Collection {
                $queries[] = [$query, $bindings];

                return collect([(object) ['kode' => 'UMU', 'cara_bayar' => 'UMUM', 'rawat_jalan' => 100000, 'rawat_inap' => 50000, 'total' => 150000]]);
            });
        });

        $result = app(CashierReport::class)->get('pembayaran-cara-bayar', CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-02'));

        $this->assertSame('Pembayaran Per Cara Bayar', $result['sections'][0]['title']);
        $this->assertSame('cara_bayar', $result['sections'][0]['chart']['category']);
        $this->assertSame(['rawat_jalan' => 'Rawat Jalan', 'rawat_inap' => 'Rawat Inap'], $result['sections'][0]['chart']['series']);
        $this->assertSame('pie', $result['sections'][0]['chart']['type']);
        $this->assertSame('total', $result['sections'][0]['chart']['scalar_key']);
        $this->assertTrue($result['sections'][0]['chart']['hide_header']);
        $this->assertStringContainsString('reg_periksa', $queries[0][0]);
        $this->assertStringContainsString('penjab', $queries[0][0]);
        $this->assertStringContainsString('pj.png_jawab AS cara_bayar', $queries[0][0]);
        $this->assertStringNotContainsString('akun_bayar', $queries[0][0]);
        $this->assertCount(4, $queries[0][1]);
    }

    public function test_revenue_method_report_includes_closing_sources(): void
    {
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->once()->withArgs(
                fn (string $query) => str_contains($query, 'detail_nota_jalan') && str_contains($query, 'detail_nota_inap') && str_contains($query, 'nota_jalan') && str_contains($query, 'nota_inap') && str_contains($query, 'reg_periksa') && str_contains($query, 'penjab') && ! str_contains($query, 'tagihan_sadewa'),
                fn (array $bindings) => count($bindings) === 4,
            )->andReturn(collect([(object) ['kode' => 'BPJ', 'cara_bayar' => 'BPJS', 'rawat_jalan' => 1, 'rawat_inap' => 2, 'total' => 3]]));
        });

        $result = app(CashierReport::class)->get('pendapatan-cara-bayar', CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-02'));

        $this->assertSame('Pendapatan Per Cara Bayar', $result['sections'][0]['title']);
        $this->assertSame(['rawat_jalan', 'rawat_inap'], array_keys($result['sections'][0]['chart']['series']));
    }
}
