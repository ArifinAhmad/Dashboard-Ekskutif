<?php

namespace App\Services\Simrs;

use Carbon\CarbonImmutable;

class CashierReport
{
    private const NON_BPJS_CONDITION = "UPPER(COALESCE(pj.png_jawab, '')) NOT LIKE '%BPJS%' AND UPPER(COALESCE(pj.png_jawab, '')) NOT LIKE '%JKN%' AND UPPER(COALESCE(pj.kd_pj, '')) NOT LIKE 'BPJ%'";

    public function __construct(private ReadOnlySimrs $simrs) {}

    public function get(string $report, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return match ($report) {
            'dashboard-pendapatan' => $this->revenueDashboard($from, $to),
            default => ['summary' => [], 'sections' => []],
        };
    }

    private function revenueDashboard(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $dates = $this->datesTwice($from, $to);
        $nonBpjs = self::NON_BPJS_CONDITION;

        $methods = $this->simrs->select(
            "SELECT pj.kd_pj AS kode, pj.png_jawab AS cara_bayar,
                SUM(x.rawat_jalan) AS rawat_jalan,
                SUM(x.rawat_inap) AS rawat_inap,
                SUM(x.transaksi) AS transaksi,
                SUM(x.total) AS total
            FROM (
                SELECT r.kd_pj, SUM(d.besar_bayar) AS rawat_jalan, 0 AS rawat_inap, COUNT(DISTINCT d.no_rawat) AS transaksi, SUM(d.besar_bayar) AS total
                FROM detail_nota_jalan d
                INNER JOIN nota_jalan n ON n.no_rawat = d.no_rawat
                INNER JOIN reg_periksa r ON r.no_rawat = d.no_rawat
                WHERE n.tanggal >= ? AND n.tanggal < ?
                GROUP BY r.kd_pj
                UNION ALL
                SELECT r.kd_pj, 0, SUM(d.besar_bayar), COUNT(DISTINCT d.no_rawat), SUM(d.besar_bayar)
                FROM detail_nota_inap d
                INNER JOIN nota_inap n ON n.no_rawat = d.no_rawat
                INNER JOIN reg_periksa r ON r.no_rawat = d.no_rawat
                WHERE n.tanggal >= ? AND n.tanggal < ?
                GROUP BY r.kd_pj
            ) x
            INNER JOIN penjab pj ON pj.kd_pj = x.kd_pj
            WHERE {$nonBpjs}
            GROUP BY pj.kd_pj, pj.png_jawab
            ORDER BY total DESC, pj.png_jawab",
            $dates
        );

        $totalRevenue = (float) $methods->sum('total');
        $totalOutpatient = (float) $methods->sum('rawat_jalan');
        $totalInpatient = (float) $methods->sum('rawat_inap');

        $monthly = $from->diffInDays($to) > 62;
        if ($from->isSameDay($to)) {
            $trend = $totalRevenue > 0
                ? collect([(object) [
                    'periode' => $from->format('d-m-Y'),
                    'rawat_jalan' => $totalOutpatient,
                    'rawat_inap' => $totalInpatient,
                    'total' => $totalRevenue,
                ]])
                : collect();
        } else {
            $sortFormat = $monthly ? '%Y-%m' : '%Y-%m-%d';
            $labelFormat = $monthly ? '%m-%Y' : '%d-%m-%Y';

            $trend = $this->simrs->select(
                "SELECT x.periode,
                    SUM(x.rawat_jalan) AS rawat_jalan,
                    SUM(x.rawat_inap) AS rawat_inap,
                    SUM(x.total) AS total
                FROM (
                    SELECT DATE_FORMAT(n.tanggal, '{$sortFormat}') AS periode_sort, DATE_FORMAT(n.tanggal, '{$labelFormat}') AS periode,
                        SUM(d.besar_bayar) AS rawat_jalan, 0 AS rawat_inap, SUM(d.besar_bayar) AS total
                    FROM detail_nota_jalan d
                    INNER JOIN nota_jalan n ON n.no_rawat = d.no_rawat
                    INNER JOIN reg_periksa r ON r.no_rawat = d.no_rawat
                    INNER JOIN penjab pj ON pj.kd_pj = r.kd_pj
                    WHERE n.tanggal >= ? AND n.tanggal < ? AND {$nonBpjs}
                    GROUP BY periode_sort, periode
                    UNION ALL
                    SELECT DATE_FORMAT(n.tanggal, '{$sortFormat}'), DATE_FORMAT(n.tanggal, '{$labelFormat}'),
                        0, SUM(d.besar_bayar), SUM(d.besar_bayar)
                    FROM detail_nota_inap d
                    INNER JOIN nota_inap n ON n.no_rawat = d.no_rawat
                    INNER JOIN reg_periksa r ON r.no_rawat = d.no_rawat
                    INNER JOIN penjab pj ON pj.kd_pj = r.kd_pj
                    WHERE n.tanggal >= ? AND n.tanggal < ? AND {$nonBpjs}
                    GROUP BY DATE_FORMAT(n.tanggal, '{$sortFormat}'), DATE_FORMAT(n.tanggal, '{$labelFormat}')
                ) x
                GROUP BY x.periode_sort, x.periode
                ORDER BY x.periode_sort",
                $dates
            );
        }

        return [
            'summary' => [
                'Total Pendapatan Non-BPJS' => $totalRevenue,
                'Pendapatan Rawat Jalan' => $totalOutpatient,
                'Pendapatan Rawat Inap' => $totalInpatient,
                'Jumlah Cara Bayar' => $methods->count(),
            ],
            'summary_formats' => [
                'Total Pendapatan Non-BPJS' => 'currency',
                'Pendapatan Rawat Jalan' => 'currency',
                'Pendapatan Rawat Inap' => 'currency',
                'Jumlah Cara Bayar' => 'number',
            ],
            'sections' => [
                [
                    'title' => 'Pendapatan & Pembayaran Per Cara Bayar (Non-BPJS)',
                    'columns' => [
                        'cara_bayar' => 'Cara Bayar',
                        'rawat_jalan' => 'Rawat Jalan',
                        'rawat_inap' => 'Rawat Inap',
                        'transaksi' => 'Transaksi',
                        'total' => 'Total',
                    ],
                    'formats' => [
                        'rawat_jalan' => 'currency',
                        'rawat_inap' => 'currency',
                        'transaksi' => 'number',
                        'total' => 'currency',
                    ],
                    'rows' => $methods,
                    'chart' => [
                        'category' => 'cara_bayar',
                        'series' => ['rawat_jalan' => 'Rawat Jalan', 'rawat_inap' => 'Rawat Inap'],
                        'type' => 'bar',
                        'scalar_key' => 'total',
                    ],
                ],
                [
                    'title' => $monthly ? 'Tren Pendapatan Non-BPJS Bulanan' : 'Tren Pendapatan Non-BPJS Harian',
                    'columns' => [
                        'periode' => 'Periode',
                        'rawat_jalan' => 'Rawat Jalan',
                        'rawat_inap' => 'Rawat Inap',
                        'total' => 'Total',
                    ],
                    'formats' => [
                        'rawat_jalan' => 'currency',
                        'rawat_inap' => 'currency',
                        'total' => 'currency',
                    ],
                    'rows' => $trend,
                    'chart' => [
                        'category' => 'periode',
                        'series' => ['rawat_jalan' => 'Rawat Jalan', 'rawat_inap' => 'Rawat Inap', 'total' => 'Total'],
                        'type' => 'area',
                    ],
                ],
            ],
        ];
    }

    private function datesTwice(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $dates = [$from->toDateString(), $to->addDay()->toDateString()];

        return [...$dates, ...$dates];
    }
}
