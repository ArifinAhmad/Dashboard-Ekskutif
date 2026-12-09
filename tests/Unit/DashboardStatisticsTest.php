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
            $mock->shouldReceive('select')->times(8)->andReturnUsing(function (string $query) use (&$queries): Collection {
                $queries[] = $query;
                if (str_contains($query, 'satu_sehat_condition')) {
                    return collect([
                        (object) ['bucket' => '2026-11', 'category' => 'condition', 'sent' => 110, 'visits' => 80],
                        (object) ['bucket' => '2026-11', 'category' => 'procedure', 'sent' => 45, 'visits' => 40],
                        (object) ['bucket' => '2026-11', 'category' => 'obs_ttv_respirasi', 'sent' => 30, 'visits' => 28],
                        (object) ['bucket' => '2026-11', 'category' => 'obs_ttv_spo2', 'sent' => 25, 'visits' => 24],
                        (object) ['bucket' => '2026-11', 'category' => 'medication_request', 'sent' => 18, 'visits' => 15],
                        (object) ['bucket' => '2026-11', 'category' => 'servicerequest_radiologi', 'sent' => 6, 'visits' => 6],
                    ]);
                }
                if (str_contains($query, 'satu_sehat_encounter')) {
                    return collect([
                        (object) ['bucket' => '2026-11', 'unit' => 'Poli Umum', 'instalasi' => 'Rawat Jalan', 'total_kunjungan' => 100, 'terkirim' => 80],
                        (object) ['bucket' => '2026-11', 'unit' => 'IGD', 'instalasi' => 'IGD', 'total_kunjungan' => 24, 'terkirim' => 12],
                        (object) ['bucket' => '2026-11', 'unit' => 'Poli Anak', 'instalasi' => 'Rawat Jalan', 'total_kunjungan' => 20, 'terkirim' => 0],
                    ]);
                }
                if (str_contains($query, 'DATE_FORMAT(r.tgl_registrasi')) {
                    return collect([(object) ['bucket' => '2026-11', 'ralan' => 120, 'igd' => 24]]);
                }
                if (str_contains($query, 'DATE_FORMAT(x.tanggal')) {
                    return collect([(object) ['bucket' => '2026-11', 'ranap' => 18]]);
                }
                if (str_contains($query, 'referensi_mobilejkn_bpjs_taskid')) {
                    return collect([
                        (object) ['task_id' => '3', 'total' => 90, 'mjkn' => 48, 'non_mjkn' => 42],
                        (object) ['task_id' => '7', 'total' => 75, 'mjkn' => 40, 'non_mjkn' => 35],
                    ]);
                }
                if (str_contains($query, 'referensi_mobilejkn_bpjs')) {
                    return collect([
                        (object) ['bucket' => '2026-11', 'poli' => 'Poli Umum', 'status' => 'Checkin', 'jenis_kunjungan' => '3 (Kontrol)', 'total' => 48],
                        (object) ['bucket' => '2026-11', 'poli' => 'Poli Umum', 'status' => 'Belum', 'jenis_kunjungan' => '3 (Kontrol)', 'total' => 8],
                        (object) ['bucket' => '2026-11', 'poli' => 'Poli Anak', 'status' => 'Batal', 'jenis_kunjungan' => '1 (Rujukan FKTP)', 'total' => 4],
                    ]);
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
        $this->assertSame(60, $result['series'][10]['mjkn_booking']);
        $this->assertSame(48, $result['series'][10]['mjkn_checkin']);
        $this->assertSame(4, $result['series'][10]['mjkn_batal']);
        $this->assertSame(92, $result['series'][10]['satusehat_sent']);
        $this->assertSame(144, $result['series'][10]['satusehat_total']);
        $this->assertSame(63.9, $result['series'][10]['satusehat_percentage']);
        $this->assertSame(110, $result['series'][10]['satusehat_condition_sent']);
        $this->assertSame(55.6, $result['series'][10]['satusehat_condition_percentage']);
        $this->assertSame(202, $result['series'][10]['satusehat_basic_sent']);
        $this->assertSame(124, $result['series'][10]['satusehat_supporting_sent']);
        $this->assertSame(326, $result['series'][10]['satusehat_all_sent']);
        $this->assertSame(59.8, $result['series'][10]['satusehat_overall_score']);
        $this->assertSame('1000266238', $result['satusehat']['orgCode']);
        $this->assertStringContainsString('7afbe4cf-32df-4738-a833-2ab378271300', $result['satusehat']['dashboardUrl']);
        $this->assertSame(1, $result['satusehat']['compliance']['categoryNumber']);
        $this->assertSame('Kategori 1', $result['satusehat']['compliance']['categoryLabel']);
        $this->assertSame(202, $result['satusehat']['compliance']['basic']['totalSent']);
        $this->assertSame(124, $result['satusehat']['compliance']['supporting']['totalSent']);
        $this->assertSame(59.8, $result['satusehat']['compliance']['basic']['averagePercentage']);
        $this->assertSame(92, $result['satusehat']['totalSent']);
        $this->assertSame(144, $result['satusehat']['totalVisits']);
        $this->assertSame(52, $result['satusehat']['unsent']);
        $this->assertSame(63.9, $result['satusehat']['percentage']);
        $this->assertSame(2, $result['satusehat']['activeUnitsCount']);
        $this->assertSame(3, $result['satusehat']['totalUnitsCount']);
        $this->assertCount(2, $result['satusehat']['byUnit']);
        $this->assertCount(2, $result['satusehat']['byInstalasi']);
        $this->assertSame('Poli Umum', $result['satusehat']['byUnit'][0]->unit);
        $this->assertCount(17, $result['satusehat']['categories']);
        $this->assertCount(4, $result['satusehat']['byGroup']);
        $this->assertSame(6, $result['satusehat']['activeCategoriesCount']);
        $this->assertSame(17, $result['satusehat']['totalCategoriesCount']);
        $this->assertSame(326, $result['satusehat']['totalAllResourcesSent']);
        $categoriesByKey = collect($result['satusehat']['categories'])->keyBy('key');
        $this->assertSame(92, $categoriesByKey->get('encounter')->sent);
        $this->assertSame(63.9, $categoriesByKey->get('encounter')->percentage);
        $this->assertSame(110, $categoriesByKey->get('condition')->sent);
        $this->assertSame(55.6, $categoriesByKey->get('condition')->percentage);
        $this->assertSame('Dasar', $categoriesByKey->get('condition')->resourceClass);
        $this->assertSame('Dasar', $categoriesByKey->get('encounter')->resourceClass);
        $this->assertSame('Penunjang', $categoriesByKey->get('observation_ttv')->resourceClass);
        $this->assertSame(55, $categoriesByKey->get('observation_ttv')->sent);
        $this->assertSame(28, $categoriesByKey->get('observation_ttv')->visits);
        $this->assertCount(2, $categoriesByKey->get('observation_ttv')->subItems);
        $this->assertSame(18, $categoriesByKey->get('medication_request')->sent);
        $this->assertSame(6, $categoriesByKey->get('service_request')->sent);
        $this->assertSame(326, $result['summary']['satusehat_all_resources_total']);
        $this->assertSame(6, $result['summary']['satusehat_active_categories_count']);
        $this->assertSame(110, $result['summary']['satusehat_condition_sent_total']);
        $this->assertSame(124, $result['summary']['satusehat_supporting_sent_total']);
        $this->assertSame(59.8, $result['summary']['satusehat_overall_score']);
        $this->assertSame(1, $result['summary']['satusehat_kemenkes_category']);
        $this->assertSame(40.0, $result['summary']['mjkn_adoption_rate']);
        $this->assertSame(60, $result['mjkn']['totalBooking']);
        $this->assertSame(48, $result['mjkn']['checkin']);
        $this->assertSame(8, $result['mjkn']['belum']);
        $this->assertSame(4, $result['mjkn']['batal']);
        $this->assertSame(90, $result['mjkn']['taskCoverage']);
        $this->assertSame(75, $result['mjkn']['taskCompleted']);
        $this->assertCount(8, $result['mjkn']['taskIds']);
        $this->assertCount(2, $result['mjkn']['byPoli']);
        $this->assertSame(5, $result['summary']['ralan_today']);
        $this->assertTrue(collect($queries)->contains(fn (string $query) => str_contains($query, 'MIN(ki.tgl_masuk)')));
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
            $mock->shouldReceive('select')->times(8)->andReturnUsing(function (string $query): Collection {
                if (str_contains($query, 'satu_sehat_condition')) {
                    return collect([
                        (object) ['bucket' => '2026-11-02', 'category' => 'condition', 'sent' => 5, 'visits' => 4],
                    ]);
                }
                if (str_contains($query, 'satu_sehat_encounter')) {
                    return collect([
                        (object) ['bucket' => '2026-11-02', 'unit' => 'Poli Umum', 'instalasi' => 'Rawat Jalan', 'total_kunjungan' => 9, 'terkirim' => 6],
                    ]);
                }
                if (str_contains($query, 'DATE_FORMAT(r.tgl_registrasi')) {
                    return collect([(object) ['bucket' => '2026-11-02', 'ralan' => 7, 'igd' => 2]]);
                }
                if (str_contains($query, 'DATE_FORMAT(x.tanggal')) {
                    return collect([(object) ['bucket' => '2026-11-02', 'ranap' => 1]]);
                }
                if (str_contains($query, 'referensi_mobilejkn_bpjs_taskid')) {
                    return collect([(object) ['task_id' => '3', 'total' => 5, 'mjkn' => 3, 'non_mjkn' => 2]]);
                }
                if (str_contains($query, 'referensi_mobilejkn_bpjs')) {
                    return collect([
                        (object) ['bucket' => '2026-11-02', 'poli' => 'Poli Umum', 'status' => 'Checkin', 'jenis_kunjungan' => '1 (Rujukan FKTP)', 'total' => 3],
                        (object) ['bucket' => '2026-11-02', 'poli' => 'Poli Umum', 'status' => 'Batal', 'jenis_kunjungan' => '1 (Rujukan FKTP)', 'total' => 1],
                    ]);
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
        $this->assertSame(4, $result['series'][1]['mjkn_booking']);
        $this->assertSame(3, $result['series'][1]['mjkn_checkin']);
        $this->assertSame(6, $result['series'][1]['satusehat_sent']);
        $this->assertSame(66.7, $result['series'][1]['satusehat_percentage']);
        $this->assertSame(5, $result['series'][1]['satusehat_condition_sent']);
        $this->assertSame(44.4, $result['series'][1]['satusehat_condition_percentage']);
        $this->assertSame(11, $result['series'][1]['satusehat_all_sent']);
        $this->assertSame(55.6, $result['series'][1]['satusehat_overall_score']);
        $this->assertSame(4, $result['satusehat']['compliance']['categoryNumber']);
        $this->assertSame(4, $result['summary']['mjkn_booking_total']);
        $this->assertSame(3, $result['summary']['mjkn_checkin_total']);
        $this->assertSame(7, $result['summary']['ralan_selected']);
        $this->assertSame(5, $result['summary']['ralan_previous_selected']);
    }

    public function test_monthly_weeks_groups_month_into_week_1_to_5_and_skips_taskid_when_disabled(): void
    {
        config(['simrs.cache_store' => 'array']);
        Cache::store('array')->flush();

        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('select')->times(7)->andReturnUsing(function (string $query): Collection {
                if (str_contains($query, 'satu_sehat_condition')) {
                    return collect([]);
                }
                if (str_contains($query, 'satu_sehat_encounter')) {
                    return collect([
                        (object) ['bucket' => '2026-11-02', 'unit' => 'Poli Umum', 'instalasi' => 'Rawat Jalan', 'total_kunjungan' => 10, 'terkirim' => 8],
                        (object) ['bucket' => '2026-11-10', 'unit' => 'Poli Umum', 'instalasi' => 'Rawat Jalan', 'total_kunjungan' => 12, 'terkirim' => 9],
                    ]);
                }
                if (str_contains($query, 'DATE_FORMAT(r.tgl_registrasi')) {
                    return collect([
                        (object) ['bucket' => '2026-11-02', 'ralan' => 10, 'igd' => 2],
                        (object) ['bucket' => '2026-11-05', 'ralan' => 5, 'igd' => 1],
                        (object) ['bucket' => '2026-11-10', 'ralan' => 12, 'igd' => 3],
                    ]);
                }
                if (str_contains($query, 'DATE_FORMAT(x.tanggal')) {
                    return collect([(object) ['bucket' => '2026-11-02', 'ranap' => 4]]);
                }
                if (str_contains($query, 'referensi_mobilejkn_bpjs')) {
                    return collect([]);
                }
                if (str_contains($query, 'ralan_today')) {
                    return collect([(object) ['ralan_selected' => 27, 'igd_selected' => 6]]);
                }

                return collect([(object) ['ranap_selected' => 4]]);
            });
        });

        $result = app(DashboardService::class)->statistics(CarbonImmutable::parse('2026-11-30'), 'monthly_weeks', 2026, 11, null, null, false);

        $this->assertCount(5, $result['series']);
        $this->assertStringStartsWith('Minggu 1', $result['series'][0]['label']);
        $this->assertStringStartsWith('Minggu 2', $result['series'][1]['label']);
        $this->assertStringStartsWith('Minggu 3', $result['series'][2]['label']);
        $this->assertStringStartsWith('Minggu 4', $result['series'][3]['label']);
        $this->assertStringStartsWith('Minggu 5', $result['series'][4]['label']);
        $this->assertSame(15, $result['series'][0]['ralan']);
        $this->assertSame(4, $result['series'][0]['ranap']);
        $this->assertSame(12, $result['series'][1]['ralan']);
    }
}
