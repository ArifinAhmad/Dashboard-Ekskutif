<?php

namespace App\Services\Simrs;

use Carbon\CarbonImmutable;

class FinanceReport
{
    public function __construct(private ReadOnlySimrs $simrs) {}

    public function get(string $report, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return match ($report) {
            'rekening-tahun' => $this->annualAccounts($from->year),
            'saldo-bulanan' => $this->monthlyBalances($from->year),
            'laporan-keuangan' => $this->financialStatement($from->year),
            default => ['summary' => [], 'sections' => []],
        };
    }

    private function annualAccounts(int $year): array
    {
        $rows = $this->accountBalances($year);

        return [
            'summary' => ['Jumlah rekening' => $rows->count(), 'Total saldo akhir' => $rows->sum('saldo_akhir')],
            'sections' => [$this->accountSection("Rekening tahun {$year}", $rows)],
        ];
    }

    private function monthlyBalances(int $year): array
    {
        $rows = $this->simrs->select(<<<'SQL'
            SELECT r.kd_rek, r.nm_rek, MONTH(j.tgl_jurnal) AS bulan,
                SUM(d.debet) AS debet, SUM(d.kredit) AS kredit
            FROM rekening r
            INNER JOIN detailjurnal d ON d.kd_rek = r.kd_rek
            INNER JOIN jurnal j ON j.no_jurnal = d.no_jurnal
            WHERE j.tgl_jurnal >= ? AND j.tgl_jurnal < ?
            GROUP BY r.kd_rek, r.nm_rek, MONTH(j.tgl_jurnal)
            ORDER BY r.kd_rek, bulan
        SQL, ["{$year}-01-01", ($year + 1).'-01-01']);

        return [
            'summary' => ['Jumlah rekening' => $rows->unique('kd_rek')->count()],
            'sections' => [[
                'title' => "Mutasi rekening bulanan {$year}",
                'columns' => ['kd_rek' => 'Kode', 'nm_rek' => 'Rekening', 'bulan' => 'Bulan', 'debet' => 'Debet', 'kredit' => 'Kredit'],
                'formats' => ['bulan' => 'number', 'debet' => 'currency', 'kredit' => 'currency'],
                'rows' => $rows,
            ]],
        ];
    }

    private function financialStatement(int $year): array
    {
        $rows = $this->accountBalances($year);
        $sections = collect([
            'Pendapatan' => $rows->where('tipe', 'R')->where('balance', 'K'),
            'Beban' => $rows->where('tipe', 'R')->where('balance', 'D'),
            'Modal' => $rows->where('tipe', 'M'),
            'Aset' => $rows->where('tipe', 'N')->where('balance', 'D'),
            'Kewajiban' => $rows->where('tipe', 'N')->where('balance', 'K'),
        ])->map(fn ($accounts, $title) => $this->accountSection($title, $accounts))->values()->all();
        $income = $rows->where('tipe', 'R')->where('balance', 'K')->sum('saldo_akhir');
        $expense = $rows->where('tipe', 'R')->where('balance', 'D')->sum('saldo_akhir');

        return [
            'summary' => ['Pendapatan' => $income, 'Beban' => $expense, 'Laba / Rugi' => $income - $expense],
            'sections' => $sections,
        ];
    }

    private function accountBalances(int $year)
    {
        return $this->simrs->select(<<<'SQL'
            SELECT r.kd_rek, r.nm_rek, r.tipe, r.balance,
                COALESCE(a.saldo_awal, 0) AS saldo_awal,
                COALESCE(m.debet, 0) AS debet, COALESCE(m.kredit, 0) AS kredit,
                COALESCE(a.saldo_awal, 0) + CASE WHEN r.balance = 'D' THEN COALESCE(m.debet, 0) - COALESCE(m.kredit, 0) ELSE COALESCE(m.kredit, 0) - COALESCE(m.debet, 0) END AS saldo_akhir
            FROM rekening r
            LEFT JOIN (SELECT kd_rek, SUM(saldo_awal) AS saldo_awal FROM rekeningtahun WHERE thn = ? GROUP BY kd_rek) a ON a.kd_rek = r.kd_rek
            LEFT JOIN (SELECT d.kd_rek, SUM(d.debet) AS debet, SUM(d.kredit) AS kredit FROM detailjurnal d INNER JOIN jurnal j ON j.no_jurnal = d.no_jurnal WHERE j.tgl_jurnal >= ? AND j.tgl_jurnal < ? GROUP BY d.kd_rek) m ON m.kd_rek = r.kd_rek
            ORDER BY r.kd_rek
        SQL, [$year, "{$year}-01-01", ($year + 1).'-01-01']);
    }

    private function accountSection(string $title, $rows): array
    {
        return [
            'title' => $title,
            'columns' => ['kd_rek' => 'Kode', 'nm_rek' => 'Rekening', 'saldo_awal' => 'Saldo Awal', 'debet' => 'Debet', 'kredit' => 'Kredit', 'saldo_akhir' => 'Saldo Akhir'],
            'formats' => ['saldo_awal' => 'currency', 'debet' => 'currency', 'kredit' => 'currency', 'saldo_akhir' => 'currency'],
            'rows' => collect($rows),
        ];
    }
}
