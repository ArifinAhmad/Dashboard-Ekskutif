<?php

namespace App\Services\Simrs;

use Carbon\CarbonImmutable;

class CashierReport
{
    public function __construct(private ReadOnlySimrs $simrs) {}

    public function get(string $report, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return match ($report) {
            'pembayaran-cara-bayar' => $this->paymentsByMethod($from, $to),
            'pendapatan-cara-bayar' => $this->revenueByMethod($from, $to),
            default => ['summary' => [], 'sections' => []],
        };
    }

    private function paymentsByMethod(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->simrs->select('SELECT pj.kd_pj AS kode, pj.png_jawab AS cara_bayar, SUM(x.rawat_jalan) AS rawat_jalan, SUM(x.rawat_inap) AS rawat_inap, SUM(x.total) AS total FROM (SELECT r.kd_pj, SUM(d.besar_bayar) AS rawat_jalan, 0 AS rawat_inap, SUM(d.besar_bayar) AS total FROM detail_nota_jalan d INNER JOIN nota_jalan n ON n.no_rawat = d.no_rawat INNER JOIN reg_periksa r ON r.no_rawat = d.no_rawat WHERE n.tanggal >= ? AND n.tanggal < ? GROUP BY r.kd_pj UNION ALL SELECT r.kd_pj, 0, SUM(d.besar_bayar), SUM(d.besar_bayar) FROM detail_nota_inap d INNER JOIN nota_inap n ON n.no_rawat = d.no_rawat INNER JOIN reg_periksa r ON r.no_rawat = d.no_rawat WHERE n.tanggal >= ? AND n.tanggal < ? GROUP BY r.kd_pj) x INNER JOIN penjab pj ON pj.kd_pj = x.kd_pj GROUP BY pj.kd_pj, pj.png_jawab ORDER BY total DESC, pj.png_jawab', $this->datesTwice($from, $to));

        return $this->chartReport('Pembayaran Per Cara Bayar', $rows, ['rawat_jalan' => 'Rawat Jalan', 'rawat_inap' => 'Rawat Inap'], 'pie', true);
    }

    private function revenueByMethod(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->simrs->select('SELECT pj.kd_pj AS kode, pj.png_jawab AS cara_bayar, SUM(x.rawat_jalan) AS rawat_jalan, SUM(x.rawat_inap) AS rawat_inap, SUM(x.total) AS total FROM (SELECT r.kd_pj, SUM(d.besar_bayar) AS rawat_jalan, 0 AS rawat_inap, SUM(d.besar_bayar) AS total FROM detail_nota_jalan d INNER JOIN nota_jalan n ON n.no_rawat = d.no_rawat INNER JOIN reg_periksa r ON r.no_rawat = d.no_rawat WHERE n.tanggal >= ? AND n.tanggal < ? GROUP BY r.kd_pj UNION ALL SELECT r.kd_pj, 0, SUM(d.besar_bayar), SUM(d.besar_bayar) FROM detail_nota_inap d INNER JOIN nota_inap n ON n.no_rawat = d.no_rawat INNER JOIN reg_periksa r ON r.no_rawat = d.no_rawat WHERE n.tanggal >= ? AND n.tanggal < ? GROUP BY r.kd_pj) x INNER JOIN penjab pj ON pj.kd_pj = x.kd_pj GROUP BY pj.kd_pj, pj.png_jawab ORDER BY total DESC, pj.png_jawab', $this->datesTwice($from, $to));

        return $this->chartReport('Pendapatan Per Cara Bayar', $rows, ['rawat_jalan' => 'Rawat Jalan', 'rawat_inap' => 'Rawat Inap']);
    }

    private function datesTwice(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $dates = [$from->toDateString(), $to->addDay()->toDateString()];

        return [...$dates, ...$dates];
    }

    private function chartReport(string $title, $rows, array $series, string $type = 'bar', bool $hideHeader = false): array
    {
        return [
            'summary' => ['Jumlah Cara Bayar' => $rows->count(), 'Total' => $rows->sum('total')],
            'sections' => [[
                'title' => $title,
                'columns' => ['cara_bayar' => 'Cara Bayar', ...collect($series)->mapWithKeys(fn ($label, $key) => [$key => $label])->all(), 'total' => 'Total'],
                'formats' => collect($series)->keys()->push('total')->mapWithKeys(fn ($key) => [$key => 'currency'])->all(),
                'rows' => $rows,
                'chart' => ['category' => 'cara_bayar', 'series' => $series, 'type' => $type, 'hide_header' => $hideHeader, 'scalar_key' => $type === 'pie' ? 'total' : null],
            ]],
        ];
    }
}
