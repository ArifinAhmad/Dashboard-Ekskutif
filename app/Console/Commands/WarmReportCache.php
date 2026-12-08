<?php

namespace App\Console\Commands;

use App\Services\Simrs\ReportManager;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class WarmReportCache extends Command
{
    protected $signature = 'simrs:warm-reports {--from=} {--to=} {--reports= : Daftar module:report dipisahkan koma}';

    protected $description = 'Menghangatkan cache Redis untuk menu laporan prioritas secara read-only';

    public function handle(ReportManager $reports): int
    {
        $to = CarbonImmutable::parse($this->option('to') ?: now()->toDateString());
        $from = CarbonImmutable::parse($this->option('from') ?: $to->subDays(29)->toDateString());
        $catalog = $this->option('reports') ? explode(',', $this->option('reports')) : config('simrs.warm_reports', []);
        $failures = 0;

        foreach ($catalog as $entry) {
            [$module, $report] = array_pad(explode(':', trim($entry), 2), 2, null);
            if (! $module || ! $report || ! isset(config("reports.{$module}.reports", [])[$report])) {
                $this->components->warn("Laporan {$entry} dilewati karena tidak terdaftar.");
                $failures++;

                continue;
            }
            try {
                $reports->get($module, $report, $from, $to);
                $this->line("<info>READY</info> {$module}/{$report}");
            } catch (\Throwable $exception) {
                $this->line("<error>FAILED</error> {$module}/{$report}: {$exception->getMessage()}");
                $failures++;
            }
        }

        $this->components->info('Warmup laporan selesai untuk periode '.$from->toDateString().' s.d. '.$to->toDateString().'.');

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
