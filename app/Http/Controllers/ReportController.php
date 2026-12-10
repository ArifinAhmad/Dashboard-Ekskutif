<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportFilterRequest;
use App\Services\AuditService;
use App\Services\BrandingService;
use App\Services\DashboardCacheService;
use App\Services\IncrementalCacheService;
use App\Services\ReportExcelService;
use App\Services\Simrs\ReadOnlySimrs;
use App\Services\Simrs\ReportManager;
use App\Services\Simrs\SimrsCache;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function show(ReportFilterRequest $request, string $module, string $report, ReadOnlySimrs $simrs, ReportManager $reports, AuditService $audit): Response|JsonResponse
    {
        [$moduleConfig, $reportConfig] = $this->configuration($module, $report);
        abort_unless($request->user()->hasPermission($this->reportPermission($moduleConfig, $reportConfig)), 403);

        $today = CarbonImmutable::today();
        $summaryCardReport = $module === 'pelayanan' && in_array($report, ['rawat-jalan', 'rawat-inap', 'igd'], true);
        $defaultThirtyDays = $module === 'pelayanan' && in_array($report, ['rawat-inap', 'igd'], true);
        $from = CarbonImmutable::parse($request->validated('from', $defaultThirtyDays ? $today->subDays(29)->toDateString() : $today->toDateString()));
        $to = CarbonImmutable::parse($request->validated('to', $today->toDateString()));
        abort_if($from->diffInDays($to) > config('simrs.date_range_max_days'), 422, 'Rentang tanggal terlalu besar.');

        $implemented = (bool) ($reportConfig['implemented'] ?? false);
        if ($request->boolean('refresh')) {
            $reports->forget($module, $report, $from, $to);
        }
        $cached = $implemented && $reports->has($module, $report, $from, $to);
        $connected = $cached || $simrs->healthy();
        $result = $connected && $implemented ? $reports->get($module, $report, $from, $to) : ['summary' => [], 'sections' => []];
        $previousResult = ['summary' => [], 'sections' => []];
        $administrativeReport = in_array($module, ['kasir', 'keuangan'], true)
            && in_array($report, ['dashboard-pendapatan', 'rekening-tahun', 'saldo-bulanan', 'laporan-keuangan'], true);
        $supportReport = ($module === 'pelayanan' && in_array($report, ['laboratorium', 'radiologi'], true))
            || in_array($module, ['farmasi', 'nonmedis', 'dapur', 'mutu'], true);
        $vueReport = $summaryCardReport || $administrativeReport || $supportReport;
        if ($connected && $implemented && ! $vueReport && ($reportConfig['presentation'] ?? 'table') !== 'chart') {
            $result['sections'] = $this->paginateSections($result['sections'], $request->query());
        }

        $canExport = $request->user()->hasPermission('report.export');
        $serviceReportInitialState = null;
        $administrativeReportInitialState = null;
        $supportReportInitialState = null;

        if ($vueReport) {
            $dashboardCache = app(DashboardCacheService::class);
            $rev = app(IncrementalCacheService::class)->moduleRevision($module);
            $payloadKey = implode(':', [
                $module, $report, $from->toDateString(), $to->toDateString(),
                'c'.(int) $connected, 'e'.(int) $canExport, "rev-{$rev}",
            ]);
            if ($request->boolean('refresh')) {
                $dashboardCache->forget('report_payload', $payloadKey);
            }

            $freshTtl = $from->diffInDays($to) >= 60
                ? max(1800, (int) config('simrs.cache_ttl', 600))
                : (int) config('simrs.cache_ttl', 600);
            $staleTtl = max($freshTtl * 4, (int) config('simrs.cache_stale_ttl', 3600));
            $buildVuePayload = function () use ($administrativeReport, $connected, $from, $module, $moduleConfig, $previousResult, $report, $reportConfig, $request, $result, $summaryCardReport, $supportReport, $to): array {
                return [
                    'service' => $summaryCardReport ? $this->serviceReportPayload($request, $module, $report, $reportConfig, $from, $to, $connected, $result, $previousResult) : null,
                    'administrative' => $administrativeReport ? $this->administrativeReportPayload($request, $module, $report, $moduleConfig, $reportConfig, $from, $to, $connected, $result) : null,
                    'support' => $supportReport ? $this->supportReportPayload($request, $module, $report, $moduleConfig, $reportConfig, $from, $to, $connected, $result) : null,
                ];
            };

            $payloadHit = false;
            $payloadStale = false;
            if ($connected && $implemented) {
                [$compiled, $payloadHit, $payloadStale] = $dashboardCache->rememberSwr('report_payload', $payloadKey, $freshTtl, $staleTtl, $buildVuePayload);
            } else {
                $compiled = $buildVuePayload();
            }

            $serviceReportInitialState = $compiled['service'];
            if (is_array($serviceReportInitialState)) {
                $serviceReportInitialState['cache'] = [
                    'store' => app(SimrsCache::class)->activeStoreName(),
                    'hit' => (bool) ($payloadHit || ($result['_cache']['hit'] ?? false)),
                    'stale' => (bool) ($payloadStale || ($result['_cache']['stale'] ?? false)),
                ];
            }
            $administrativeReportInitialState = $compiled['administrative'];
            $supportReportInitialState = $compiled['support'];
        }
        $audit->record($request, 'report.view', $module, compact('report', 'from', 'to', 'implemented'));

        if ($summaryCardReport && $request->wantsJson() && is_array($serviceReportInitialState)) {
            return response()->json($serviceReportInitialState)
                ->header('Cache-Control', 'private, no-store, max-age=0');
        }

        return response()->view('reports.show', compact('module', 'report', 'moduleConfig', 'reportConfig', 'from', 'to', 'connected', 'implemented', 'result', 'previousResult', 'serviceReportInitialState', 'administrativeReportInitialState', 'supportReportInitialState'))
            ->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    public function export(ReportFilterRequest $request, string $module, string $report, ReadOnlySimrs $simrs, ReportManager $reports, AuditService $audit, ReportExcelService $excel): StreamedResponse
    {
        [$moduleConfig, $reportConfig] = $this->configuration($module, $report);
        abort_unless($request->user()->hasPermission($this->reportPermission($moduleConfig, $reportConfig)) && $request->user()->hasPermission('report.export'), 403);
        abort_unless($reportConfig['implemented'] ?? false, 503);
        abort_if(($reportConfig['export'] ?? true) === false, 404);
        $today = now()->toDateString();
        $from = CarbonImmutable::parse($request->validated('from', $today));
        $to = CarbonImmutable::parse($request->validated('to', $today));
        abort_if($from->diffInDays($to) > config('simrs.date_range_max_days'), 422, 'Rentang tanggal terlalu besar.');
        abort_unless($reports->has($module, $report, $from, $to) || $simrs->healthy(), 503);
        $result = $reports->get($module, $report, $from, $to);
        $totalRows = collect($result['sections'])->sum(fn ($section) => collect($section['rows'])->count());
        abort_if($totalRows > config('simrs.sync_export_max_rows'), 422, 'Data terlalu besar untuk ekspor langsung. Persempit rentang tanggal.');
        $audit->record($request, 'report.export', $module, compact('report', 'from', 'to'));

        $filename = "{$module}-{$report}-{$from->toDateString()}-{$to->toDateString()}.xlsx";

        return response()->streamDownload(function () use ($excel, $result, $moduleConfig, $reportConfig, $from, $to, $filename): void {
            $excel->download($result['sections'], $moduleConfig['label'], $reportConfig['label'], $from, $to, $filename);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function exportPdf(ReportFilterRequest $request, string $module, string $report, ReadOnlySimrs $simrs, ReportManager $reports, AuditService $audit, BrandingService $branding): Response
    {
        [$moduleConfig, $reportConfig] = $this->configuration($module, $report);
        abort_unless($request->user()->hasPermission($this->reportPermission($moduleConfig, $reportConfig)) && $request->user()->hasPermission('report.export'), 403);
        abort_unless($reportConfig['implemented'] ?? false, 503);
        abort_if(($reportConfig['export'] ?? true) === false, 404);
        $today = now()->toDateString();
        $from = CarbonImmutable::parse($request->validated('from', $today));
        $to = CarbonImmutable::parse($request->validated('to', $today));
        abort_if($from->diffInDays($to) > config('simrs.date_range_max_days'), 422, 'Rentang tanggal terlalu besar.');
        abort_unless($reports->has($module, $report, $from, $to) || $simrs->healthy(), 503);
        $result = $reports->get($module, $report, $from, $to);
        $totalRows = collect($result['sections'])->sum(fn ($section) => collect($section['rows'])->count());
        abort_if($totalRows > config('simrs.sync_pdf_max_rows'), 422, 'Data terlalu besar untuk PDF langsung. Persempit rentang tanggal.');
        $audit->record($request, 'report.export_pdf', $module, compact('report', 'from', 'to'));

        return Pdf::loadView('reports.pdf', [
            'moduleConfig' => $moduleConfig,
            'reportConfig' => $reportConfig,
            'from' => $from,
            'to' => $to,
            'result' => $result,
            'logoDataUri' => $branding->logoDataUri(),
            'hospital' => $branding->hospitalProfile(),
        ])->setPaper('a4', 'landscape')->download("{$module}-{$report}-{$from->toDateString()}-{$to->toDateString()}.pdf");
    }

    public function data(ReportFilterRequest $request, string $module, string $report, ReadOnlySimrs $simrs, ReportManager $reports): JsonResponse
    {
        [$moduleConfig, $reportConfig] = $this->configuration($module, $report);
        abort_unless($request->user()->hasPermission($this->reportPermission($moduleConfig, $reportConfig)), 403);
        abort_unless($reportConfig['implemented'] ?? false, 503);
        $validated = validator($request->query(), [
            'section' => ['required', 'integer', 'min:0'],
            'page' => ['required', 'integer', 'min:2'],
            'sort' => ['nullable', 'string', 'max:100'],
            'direction' => ['nullable', 'in:asc,desc'],
        ])->validate();
        $today = now()->toDateString();
        $from = CarbonImmutable::parse($request->validated('from', $today));
        $to = CarbonImmutable::parse($request->validated('to', $today));
        abort_if($from->diffInDays($to) > config('simrs.date_range_max_days'), 422, 'Rentang tanggal terlalu besar.');
        abort_unless($reports->has($module, $report, $from, $to) || $simrs->healthy(), 503);

        $result = $reports->get($module, $report, $from, $to);
        $sectionIndex = (int) $validated['section'];
        abort_unless(isset($result['sections'][$sectionIndex]), 404);
        $query = [
            'section_page' => [$sectionIndex => (int) $validated['page']],
            'section_sort' => [$sectionIndex => $validated['sort'] ?? null],
            'section_direction' => [$sectionIndex => $validated['direction'] ?? null],
        ];
        $section = $this->paginateSections($result['sections'], $query)[$sectionIndex];

        return response()->json([
            'html' => view('reports.partials.rows', ['section' => $section])->render(),
            'page' => $section['page'],
            'last_page' => $section['last_page'],
            'shown' => min($section['row_offset'] + collect($section['rows'])->count(), $section['total_rows']),
            'total' => $section['total_rows'],
        ])->header('Cache-Control', 'private, no-store, max-age=0');
    }

    private function configuration(string $module, string $report): array
    {
        $moduleConfig = config("reports.{$module}");
        $reportConfig = $moduleConfig['reports'][$report] ?? null;
        abort_unless($moduleConfig && $reportConfig, 404);

        return [$moduleConfig, $reportConfig];
    }

    private function reportPermission(array $moduleConfig, array $reportConfig): string
    {
        return $reportConfig['permission'] ?? $moduleConfig['permission'];
    }

    private function paginateSections(array $sections, array $query): array
    {
        $perPage = config('simrs.report_page_size');

        return collect($sections)->map(function (array $section, int $index) use ($query, $perPage): array {
            $rows = collect($section['rows']);
            $sortableColumns = array_keys($section['columns']);
            $requestedSortColumn = data_get($query, "section_sort.{$index}");
            $sortColumn = filled($requestedSortColumn) ? $requestedSortColumn : $this->defaultSortColumn($section);
            $requestedSortDirection = data_get($query, "section_direction.{$index}");
            $sortDirection = filled($requestedSortDirection) ? $requestedSortDirection : (filled($requestedSortColumn) ? 'asc' : 'desc');
            if (in_array($sortColumn, $sortableColumns, true) && in_array($sortDirection, ['asc', 'desc'], true)) {
                $rows = $rows->sort(function ($left, $right) use ($sortColumn, $sortDirection): int {
                    $leftValue = data_get($left, $sortColumn);
                    $rightValue = data_get($right, $sortColumn);
                    $comparison = is_numeric($leftValue) && is_numeric($rightValue)
                        ? (float) $leftValue <=> (float) $rightValue
                        : strnatcasecmp((string) $leftValue, (string) $rightValue);

                    return $sortDirection === 'desc' ? -$comparison : $comparison;
                })->values();
            } else {
                $sortColumn = null;
                $sortDirection = 'asc';
            }
            $lastPage = max(1, (int) ceil($rows->count() / $perPage));
            $page = min($lastPage, max(1, (int) data_get($query, "section_page.{$index}", 1)));
            $section['total_rows'] = $rows->count();
            $section['page'] = $page;
            $section['last_page'] = $lastPage;
            $section['row_offset'] = ($page - 1) * $perPage;
            $section['sort_column'] = $sortColumn;
            $section['sort_direction'] = $sortDirection;
            $section['rows'] = $rows->slice($section['row_offset'], $perPage)->values();

            return $section;
        })->all();
    }

    private function defaultSortColumn(array $section): ?string
    {
        $columns = $section['columns'] ?? [];
        $formats = $section['formats'] ?? [];

        foreach (['stok', 'total', 'jumlah'] as $column) {
            if (array_key_exists($column, $columns) && in_array($formats[$column] ?? null, ['number', 'currency'], true)) {
                return $column;
            }
        }

        return null;
    }

    private function serviceReportPayload(ReportFilterRequest $request, string $module, string $report, array $reportConfig, CarbonImmutable $from, CarbonImmutable $to, bool $connected, array $result, array $previousResult): array
    {
        $palette = ['#0d9488', '#6366f1', '#f43f5e', '#3b82f6', '#f59e0b', '#06b6d4', '#a855f7', '#84cc16'];
        $previousSections = collect($previousResult['sections'] ?? [])->keyBy('title');
        $sections = collect($result['sections'] ?? [])->map(function (array $section, int $index) use ($module, $palette, $previousSections, $report): array {
            $rows = collect($section['rows']);
            $formats = collect($section['formats'] ?? []);
            $numericKeys = $formats->filter(fn ($format) => in_array($format, ['number', 'currency'], true))->keys();
            if ($numericKeys->isEmpty()) {
                $numericKeys = collect(array_keys($section['columns']))->filter(fn (string $key) => $rows->contains(fn ($row) => is_numeric(data_get($row, $key))));
            }
            if ($module === 'pelayanan' && $report === 'rawat-inap' && $numericKeys->isNotEmpty()) {
                $rows = $rows->filter(fn ($row) => $numericKeys->contains(fn (string $key) => (float) data_get($row, $key, 0) != 0.0))->values();
            }
            $categoryKeys = collect(array_keys($section['columns']))->reject(fn (string $key) => $numericKeys->contains($key));
            $seriesKeys = $numericKeys->count() > 1 ? $numericKeys->reject(fn (string $key) => $key === 'total') : $numericKeys;
            if ($seriesKeys->isEmpty() && $numericKeys->contains('total')) {
                $seriesKeys = collect(['total']);
            }
            $categories = $rows->map(fn ($row) => $categoryKeys->map(fn (string $key) => (string) data_get($row, $key, '-'))->filter()->implode(' · '))->values();
            $series = $seriesKeys->map(fn (string $key) => [
                'key' => $key,
                'name' => $section['columns'][$key] ?? str($key)->headline()->toString(),
                'data' => $rows->map(fn ($row) => (float) data_get($row, $key, 0))->values(),
            ])->values();
            $primaryKey = $numericKeys->contains('total') ? 'total' : $seriesKeys->first();
            $current = (float) $rows->sum(fn ($row) => (float) data_get($row, $primaryKey, 0));
            $previousRows = collect(data_get($previousSections->get($section['title']), 'rows', []));
            $previous = (float) $previousRows->sum(fn ($row) => (float) data_get($row, $primaryKey, 0));
            $delta = $previous > 0 ? round(($current - $previous) / $previous * 100, 1) : null;

            return [
                'id' => 'section-'.$index,
                'title' => $section['title'],
                'periodGroup' => str_contains($section['title'], 'Per Bulan')
                    ? 'monthly'
                    : (str_contains($section['title'], 'Per Minggu')
                        ? 'weekly'
                        : (str_contains($section['title'], 'Per Tanggal') ? 'daily' : 'general')),
                'chartType' => 'area',
                'format' => $formats->contains('currency') ? 'currency' : 'number',
                'categories' => $categories,
                'series' => $series,
                'value' => $current,
                'delta' => $delta,
                'color' => $palette[$index % count($palette)],
                'rows' => $rows->map(function ($row, int $rowIndex) use ($categories, $seriesKeys, $section): array {
                    return [
                        'label' => $categories[$rowIndex] ?: 'Kategori '.($rowIndex + 1),
                        'values' => $seriesKeys->map(fn (string $key) => [
                            'label' => $section['columns'][$key] ?? str($key)->headline()->toString(),
                            'value' => (float) data_get($row, $key, 0),
                            'format' => $section['formats'][$key] ?? 'number',
                        ])->values(),
                    ];
                })->values(),
            ];
        })->values();

        return [
            'module' => $module,
            'report' => $report,
            'title' => $reportConfig['label'],
            'connected' => $connected,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'summary' => $report === 'rawat-inap'
                ? collect($result['summary'] ?? [])->filter(fn ($value) => (float) $value != 0.0)->all()
                : ($result['summary'] ?? []),
            'mjkn' => $result['mjkn'] ?? null,
            'sections' => $sections,
            'routes' => [
                'show' => route('reports.show', [$module, $report]),
                'excel' => $request->user()->hasPermission('report.export') ? route('reports.export', [$module, $report]) : null,
                'pdf' => $request->user()->hasPermission('report.export') ? route('reports.export.pdf', [$module, $report]) : null,
            ],
        ];
    }

    private function administrativeReportPayload(ReportFilterRequest $request, string $module, string $report, array $moduleConfig, array $reportConfig, CarbonImmutable $from, CarbonImmutable $to, bool $connected, array $result): array
    {
        return [
            'module' => $module,
            'report' => $report,
            'moduleLabel' => $moduleConfig['label'],
            'title' => $reportConfig['label'],
            'connected' => $connected,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'summary' => $result['summary'] ?? [],
            'summaryFormats' => $result['summary_formats'] ?? [],
            'sections' => collect($result['sections'] ?? [])->map(fn (array $section) => [
                'title' => $section['title'],
                'columns' => $section['columns'],
                'formats' => $section['formats'] ?? [],
                'rows' => collect($section['rows'])->map(fn ($row) => (array) $row)->values(),
                'chart' => $section['chart'] ?? null,
            ])->values(),
            'routes' => [
                'show' => route('reports.show', [$module, $report]),
                'excel' => ($reportConfig['export'] ?? true) && $request->user()->hasPermission('report.export') ? route('reports.export', [$module, $report]) : null,
                'pdf' => ($reportConfig['export'] ?? true) && $request->user()->hasPermission('report.export') ? route('reports.export.pdf', [$module, $report]) : null,
            ],
        ];
    }

    private function supportReportPayload(ReportFilterRequest $request, string $module, string $report, array $moduleConfig, array $reportConfig, CarbonImmutable $from, CarbonImmutable $to, bool $connected, array $result): array
    {
        $monthKeys = collect(range(1, 12))->map(fn (int $month) => 'bulan_'.$month);

        return [
            'module' => $module,
            'report' => $report,
            'moduleLabel' => $moduleConfig['label'],
            'title' => $reportConfig['label'],
            'connected' => $connected,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'summary' => $result['summary'] ?? [],
            'summaryFormats' => $result['summary_formats'] ?? [],
            'sections' => collect($result['sections'] ?? [])->map(function (array $section) use ($monthKeys, $report): array {
                $columns = $section['columns'];
                $formats = $section['formats'] ?? [];
                $numericKeys = collect(array_keys($columns))->filter(fn (string $key) => in_array($formats[$key] ?? null, ['number', 'currency', 'duration'], true));
                $rows = collect($section['rows'])
                    ->map(fn ($row) => (array) $row)
                    ->when($numericKeys->isNotEmpty() && $report !== 'darurat-stok', fn ($items) => $items->filter(
                        fn (array $row) => $numericKeys->contains(fn (string $key) => (float) ($row[$key] ?? 0) > 0)
                    ))
                    ->values();
                $categoryKey = collect(array_keys($columns))->first(fn (string $key) => ! $numericKeys->contains($key) && ! str_contains($key, 'kode')) ?? array_key_first($columns);
                $monthly = $monthKeys->every(fn (string $key) => array_key_exists($key, $columns));
                $chartKeys = $monthly
                    ? $monthKeys
                    : $numericKeys->reject(fn (string $key) => in_array($key, ['harga', 'dasar'], true))->take(4)->values();
                if ($report === 'sisa-stok' && $numericKeys->contains('nilai_aset')) {
                    $chartKeys = collect(['nilai_aset']);
                } elseif ($report === 'darurat-stok' && $numericKeys->contains('saat_ini') && $numericKeys->contains('minimal')) {
                    $chartKeys = collect(['saat_ini', 'minimal']);
                } elseif ($report === 'kedaluwarsa' && $numericKeys->contains('sisa')) {
                    $chartKeys = collect(['sisa']);
                } elseif (in_array($report, ['pemberian-obat', 'obat-per-poli', 'obat-per-dokter'], true) && $numericKeys->contains('jumlah')) {
                    $chartKeys = collect(['jumlah']);
                }

                return [
                    'title' => $section['title'],
                    'columns' => $columns,
                    'formats' => $formats,
                    'rows' => $rows,
                    'categoryKey' => $categoryKey,
                    'chartType' => $monthly ? 'line' : ($chartKeys->count() > 1 ? 'bar' : 'bar'),
                    'chartKeys' => $chartKeys,
                    'monthly' => $monthly,
                ];
            })->values(),
            'routes' => [
                'show' => route('reports.show', [$module, $report]),
                'excel' => ($reportConfig['export'] ?? true) && $request->user()->hasPermission('report.export') ? route('reports.export', [$module, $report]) : null,
                'pdf' => ($reportConfig['export'] ?? true) && $request->user()->hasPermission('report.export') ? route('reports.export.pdf', [$module, $report]) : null,
            ],
        ];
    }
}
