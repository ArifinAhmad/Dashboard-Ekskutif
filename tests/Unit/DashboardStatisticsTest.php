<?php

namespace Tests\Unit;

use App\Services\Simrs\DashboardService;
use App\Services\Simrs\ReadOnlySimrs;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;
use Tests\TestCase;

class DashboardStatisticsTest extends TestCase
{
    public function test_monthly_statistics_fill_empty_buckets_and_exclude_duplicate_inpatient_rows(): void
    {
        config(['simrs.cache_store' => 'array']);
        Cache::store('array')->flush();
        $queries = [];

        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock) use (&$queries): void {
            $mock->shouldReceive('select')->times(4)->andReturnUsing(function (string $query) use (&$queries): Collection {
                $queries[] = $query;
                if (str_contains($query, 'DATE_FORMAT(r.tgl_registrasi')) {
                    return collect([(object) ['bucket' => '2026-11', 'ralan' => 120, 'igd' => 24]]);
                }
                if (str_contains($query, 'DATE_FORMAT(ki.tgl_masuk')) {
                    return collect([(object) ['bucket' => '2026-11', 'ranap' => 18]]);
                }
                if (str_contains($query, 'ralan_today')) {
                    return collect([(object) ['ralan_today' => 5, 'igd_today' => 2, 'ralan_month' => 120, 'igd_month' => 24, 'ralan_year' => 900, 'igd_year' => 180, 'ralan_previous_month' => 100, 'igd_previous_month' => 20, 'ralan_previous_year' => 800, 'igd_previous_year' => 160]]);
                }

                return collect([(object) ['ranap_today' => 1, 'ranap_month' => 18, 'ranap_year' => 140, 'ranap_previous_month' => 15, 'ranap_previous_year' => 120]]);
            });
        });

        $result = app(DashboardService::class)->statistics(CarbonImmutable::parse('2026-11-24'), 'monthly', 2026, 11);

        $this->assertCount(12, $result['series']);
        $this->assertSame(0, $result['series'][0]['ralan']);
        $this->assertSame(120, $result['series'][10]['ralan']);
        $this->assertSame(18, $result['series'][10]['ranap']);
        $this->assertSame(5, $result['summary']['ralan_today']);
        $this->assertTrue(collect($queries)->contains(fn (string $query) => str_contains($query, 'NOT EXISTS')));
        $this->assertTrue(collect($queries)->filter(fn (string $query) => str_contains($query, 'kamar_inap'))->every(fn (string $query) => str_contains($query, "stts_pulang <> 'Pindah Kamar'")));
        $this->assertTrue(collect($queries)->filter(fn (string $query) => str_contains($query, 'reg_periksa'))->every(fn (string $query) => str_contains($query, "stts <> 'Batal'")));
        $this->assertTrue(collect($queries)->contains(fn (string $query) => str_contains($query, 'SUM(r.kd_poli <> ?) AS ralan')));
        $this->assertFalse(collect($queries)->contains(fn (string $query) => str_contains($query, "status_lanjut = 'Ralan'")));
        $this->assertTrue(collect($queries)->every(fn (string $query) => str_contains($query, '?')));
    }

    public function test_custom_range_uses_daily_buckets_and_selected_period_summary(): void
    {
        config(['simrs.cache_store' => 'array']);
        Cache::store('array')->flush();

        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->times(4)->andReturnUsing(function (string $query): Collection {
                if (str_contains($query, 'DATE_FORMAT(r.tgl_registrasi')) {
                    return collect([(object) ['bucket' => '2026-11-02', 'ralan' => 7, 'igd' => 2]]);
                }
                if (str_contains($query, 'DATE_FORMAT(ki.tgl_masuk')) {
                    return collect([(object) ['bucket' => '2026-11-02', 'ranap' => 1]]);
                }
                if (str_contains($query, 'ralan_today')) {
                    return collect([(object) ['ralan_selected' => 7, 'igd_selected' => 2, 'ralan_previous_selected' => 5, 'igd_previous_selected' => 1]]);
                }

                return collect([(object) ['ranap_selected' => 1, 'ranap_previous_selected' => 2]]);
            });
        });

        $result = app(DashboardService::class)->statistics(
            CarbonImmutable::parse('2026-11-03'),
            'range',
            2026,
            11,
            CarbonImmutable::parse('2026-11-01'),
            CarbonImmutable::parse('2026-11-03'),
        );

        $this->assertCount(3, $result['series']);
        $this->assertSame(7, $result['series'][1]['ralan']);
        $this->assertSame(7, $result['summary']['ralan_selected']);
        $this->assertSame(5, $result['summary']['ralan_previous_selected']);
    }
}
