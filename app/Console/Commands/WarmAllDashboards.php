<?php

namespace App\Console\Commands;

use App\Services\Simrs\DashboardService;
use App\Services\Simrs\ReportManager;
use App\Services\SupportOverviewService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class WarmAllDashboards extends Command
{
    protected $signature = 'simrs:warm-all
        {--date= : Tanggal acuan dalam format YYYY-MM-DD (default hari ini)}
        {--reports= : Daftar module:report dipisahkan koma}
        {--long-ranges : Hangatkan juga preset 3, 6, dan 9 bulan untuk Dashboard Utama dan Pelayanan}';

    protected $description = 'Menghangatkan cache Redis/lokal seluruh dashboard (Utama, Pelayanan, Penunjang, Farmasi, Tata Usaha, Mutu)';

    public function handle(DashboardService $dashboard, ReportManager $reports, SupportOverviewService $supportOverview): int
    {
        $today = CarbonImmutable::parse($this->option('date') ?: now()->toDateString());
        $from30 = $today->subDays(29);
        $failures = 0;

        // 1. Dashboard Utama (range hari ini, 7 hari, bulan ini, revenue-only, mingguan, bulanan minggu 1-4, 12 bulan)
        try {
            $dashboard->get($today, $today, true, false, true);
            $dashboard->statistics($today, 'range', $today->year, $today->month, $today, $today, false);
            $dashboard->statistics($today, 'range', $today->year, $today->month, $today->subDays(6), $today, false);
            $dashboard->statistics($today, 'range', $today->year, $today->month, $today->startOfMonth(), $today, false);
            $dashboard->statistics($today, 'weekly', $today->year, $today->month, null, null, false);
            $dashboard->statistics($today, 'monthly_weeks', $today->year, $today->month, null, null, false);
            $dashboard->statistics($today, 'monthly', $today->year, $today->month, null, null, false);
            if ($this->option('long-ranges')) {
                foreach ([3, 6, 9] as $months) {
                    $rangeStart = $today->startOfMonth()->subMonths($months - 1);
                    $dashboard->get($rangeStart, $today, true, false, true);
                    $dashboard->statistics($today, 'range', $today->year, $today->month, $rangeStart, $today, false);
                }
            }
            $this->line('<info>READY</info> dashboard-utama (hari ini, mingguan, minggu 1-4, bulanan)');
        } catch (\Throwable $exception) {
            $failures++;
            $this->line('<error>FAILED</error> dashboard-utama: '.$exception->getMessage());
        }

        // 2. Seluruh Dashboard Laporan (Pelayanan, Farmasi, Kasir/Tata Usaha, Mutu)
        $catalog = $this->option('reports')
            ? array_values(array_filter(array_map('trim', explode(',', (string) $this->option('reports')))))
            : config('simrs.warm_reports', []);

        foreach ($catalog as $entry) {
            [$module, $report] = array_pad(explode(':', $entry, 2), 2, null);
            if (! $module || ! $report || ! isset(config("reports.{$module}.reports", [])[$report])) {
                continue;
            }
            $defaultFrom = $module === 'pelayanan' && in_array($report, ['rawat-inap', 'igd'], true)
                ? $from30
                : $today;

            try {
                $reports->get($module, $report, $defaultFrom, $today);
                if ($defaultFrom->notEqualTo($from30) && in_array($module, ['farmasi', 'pelayanan'], true)) {
                    $reports->get($module, $report, $from30, $today);
                }
                if ($this->option('long-ranges') && (
                    ($module === 'pelayanan' && in_array($report, ['rawat-jalan', 'rawat-inap', 'igd'], true))
                    || ($module === 'kasir' && $report === 'dashboard-pendapatan')
                )) {
                    if ($module === 'pelayanan' && $report === 'rawat-jalan') {
                        $reports->get($module, $report, $today->subDays(6), $today);
                        $reports->get($module, $report, $today->startOfMonth(), $today);
                    }
                    foreach ([3, 6, 9] as $months) {
                        $rangeStart = $today->startOfMonth()->subMonths($months - 1);
                        $reports->get($module, $report, $rangeStart, $today);
                    }
                }
                $this->line("<info>READY</info> {$module}/{$report}");
            } catch (\Throwable $exception) {
                $failures++;
                $this->line("<error>FAILED</error> {$module}/{$report}: {$exception->getMessage()}");
            }
        }

        // 3. Dashboard Penunjang (/penunjang) — Hari Ini, Mingguan (7 Hari), Bulan Ini, dan 3/6/9 Bulan
        if (! $this->option('reports')) {
            try {
                $supportRanges = [
                    [$today, $today],
                    [$today->subDays(6), $today],
                    [$today->startOfMonth(), $today],
                ];
                if ($this->option('long-ranges')) {
                    foreach ([3, 6, 9] as $months) {
                        $supportRanges[] = [$today->startOfMonth()->subMonths($months - 1), $today];
                    }
                }
                foreach ($supportRanges as [$rangeFrom, $rangeTo]) {
                    $supportOverview->get($rangeFrom, $rangeTo, true, true);
                    $supportOverview->get($rangeFrom, $rangeTo, true, false);
                }
                $this->line('<info>READY</info> dashboard-penunjang (hari ini, 7 hari, bulan ini'.($this->option('long-ranges') ? ', 3/6/9 bulan' : '').')');
            } catch (\Throwable $exception) {
                $failures++;
                $this->line('<error>FAILED</error> dashboard-penunjang: '.$exception->getMessage());
            }
        }

        Log::info('simrs:warm-all selesai dijalankan.', [
            'date' => $today->toDateString(),
            'reports_count' => count($catalog),
            'failures' => $failures,
        ]);

        $this->components->info('Warmup seluruh dashboard selesai untuk acuan '.$today->toDateString().'.');

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
