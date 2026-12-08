<?php

namespace App\Console\Commands;

use App\Services\IncrementalCacheService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class SyncIncrementalCache extends Command
{
    protected $signature = 'cache:sync-incremental
        {--dataset= : Nama dataset tertentu (kosongkan untuk semua dataset)}
        {--force : Reset penuh Redis cache dan lakukan initial load ulang}
        {--skip-warm : Jangan jalankan pemanasan otomatis dashboard/laporan setelah delta}';

    protected $description = 'Sinkronisasi inkremental (Delta Sync) data SIMRS ke Redis Hash menggunakan watermark & atomic lock';

    public function handle(IncrementalCacheService $incremental): int
    {
        $datasetOption = $this->option('dataset') ? trim((string) $this->option('dataset')) : null;
        $force = (bool) $this->option('force');
        $skipWarm = (bool) $this->option('skip-warm');

        $targets = $datasetOption !== null ? [$datasetOption] : array_keys($incremental->datasets());
        $rows = [];
        $totalDelta = 0;
        $affectedModules = [];
        $failures = 0;

        foreach ($targets as $dataset) {
            try {
                $result = $force
                    ? $incremental->forceRefresh($dataset)
                    : $incremental->syncDeltaData($dataset);

                $synced = (int) ($result['synced_rows'] ?? 0);
                $totalDelta += $synced;
                if ($synced > 0) {
                    foreach ($result['affected_modules'] ?? [] as $module) {
                        $affectedModules[$module] = true;
                    }
                }

                $rows[] = [
                    $dataset,
                    (string) ($result['mode'] ?? '-'),
                    (string) ($result['status'] ?? '-'),
                    number_format($synced, 0, ',', '.'),
                    number_format((int) ($result['total_rows'] ?? 0), 0, ',', '.'),
                    (string) ($result['watermark'] ?? '-'),
                    ((int) ($result['duration_ms'] ?? 0)).' ms',
                ];
            } catch (\Throwable $exception) {
                $failures++;
                $rows[] = [$dataset, $force ? 'force_refresh' : 'delta_sync', 'FAILED', '0', '-', '-', $exception->getMessage()];
                $this->components->error("Dataset [{$dataset}] gagal disinkronisasi: {$exception->getMessage()}");
            }
        }

        $this->table(
            ['Dataset', 'Mode', 'Status', 'Baris Delta', 'Total di Redis', 'Watermark Terakhir', 'Durasi'],
            $rows
        );

        Log::info('cache:sync-incremental selesai dijalankan.', [
            'datasets' => $targets,
            'force' => $force,
            'total_delta_rows' => $totalDelta,
            'affected_modules' => array_keys($affectedModules),
            'failures' => $failures,
        ]);

        if (! $skipWarm && ($totalDelta > 0 || $force)) {
            if (isset($affectedModules['dashboard']) || $force) {
                $this->components->info('Delta terdeteksi pada domain dashboard — memperbarui cache dashboard di latar belakang...');
                Artisan::call('simrs:warm-dashboard');
            }

            $warmReports = collect(config('simrs.warm_reports', []))
                ->filter(function (string $entry) use ($affectedModules, $force): bool {
                    if ($force) {
                        return true;
                    }
                    [$module] = array_pad(explode(':', $entry, 2), 2, '');

                    return isset($affectedModules[$module]);
                })
                ->values();

            if ($warmReports->isNotEmpty()) {
                $this->components->info('Delta terdeteksi pada modul laporan — menyegarkan laporan prioritas terdampak...');
                Artisan::call('simrs:warm-reports', ['--reports' => $warmReports->implode(',')]);
            }
        } elseif ($totalDelta === 0 && ! $force) {
            $this->components->info('Tidak ada baris delta baru — cache Redis existing dipertahankan tanpa query berat ulang.');
        }

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
