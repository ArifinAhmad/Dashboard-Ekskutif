<?php

namespace App\Http\Controllers;

use App\Http\Requests\InnovationRecordRequest;
use App\Services\AuditService;
use App\Services\DashboardCacheService;
use App\Services\InnovationCatalog;
use App\Services\ReportExcelService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InnovationDataController extends Controller
{
    public function __construct(private InnovationCatalog $catalog, private DashboardCacheService $dashboardCache) {}

    public function index(Request $request, string $type): View
    {
        $definition = $this->catalog->findOrFail($type);
        $modelClass = $definition['model'];
        $validated = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
        ]);
        $selectedYear = isset($validated['year']) ? (int) $validated['year'] : null;

        $cachedData = $this->dashboardCache->remember('innovation', "index:{$type}:y".($selectedYear ?? 'all'), function () use ($definition, $modelClass, $selectedYear, $type): array {
            $availableYears = $modelClass::query()
                ->select('tahun')
                ->distinct()
                ->orderByDesc('tahun')
                ->pluck('tahun')
                ->map(fn ($year) => (int) $year)
                ->values()
                ->all();

            $allExistingPeriods = $modelClass::query()
                ->select(['id', 'tahun', 'periode'])
                ->orderBy('tahun')
                ->orderBy('periode')
                ->get()
                ->map(fn ($row) => [
                    'id' => (int) $row->id,
                    'tahun' => (int) $row->tahun,
                    'periode' => (string) $row->periode,
                ])
                ->values()
                ->all();

            $records = $modelClass::query()
                ->when($selectedYear !== null, fn ($query) => $query->where('tahun', $selectedYear))
                ->orderBy('tahun')
                ->orderBy('id')
                ->get()
                ->map(function ($row) use ($type, $definition) {
                    $data = [
                        'id' => (int) $row->id,
                        'tahun' => (int) $row->tahun,
                        'periode' => (string) $row->periode,
                        'periodLabel' => $row->periode === 'Tahunan' ? (string) $row->tahun : "{$row->periode} {$row->tahun}",
                        'updateUrl' => route('innovations.update', [$type, $row->id]),
                        'deleteUrl' => route('innovations.destroy', [$type, $row->id]),
                    ];

                    foreach ($definition['numericFields'] as $field) {
                        $value = $row->{$field};
                        $data[$field] = $value === null ? null : (int) $value;
                    }

                    return $data;
                })
                ->values()
                ->all();

            return [
                'availableYears' => $availableYears,
                'existingPeriods' => $allExistingPeriods,
                'rows' => $records,
            ];
        });

        $innovationState = [
            'type' => $type,
            'title' => $definition['title'],
            'subtitle' => $definition['subtitle'],
            'selectedYear' => $selectedYear,
            'availableYears' => $cachedData['availableYears'],
            'existingPeriods' => $cachedData['existingPeriods'],
            'rows' => $cachedData['rows'],
            'routes' => [
                'index' => route('innovations.index', $type),
                'store' => route('innovations.store', $type),
                'exportExcel' => route('innovations.export.excel', array_filter(['type' => $type, 'year' => $selectedYear])),
                'exportCsv' => route('innovations.export.csv', array_filter(['type' => $type, 'year' => $selectedYear])),
            ],
            'csrf' => csrf_token(),
            'errors' => session('errors')?->all() ?? [],
            'oldInput' => old(),
            'oldRecordId' => old('_record_id'),
        ];

        return view('innovations.index', [
            'title' => $definition['title'],
            'innovationState' => $innovationState,
        ]);
    }

    public function store(InnovationRecordRequest $request, string $type, AuditService $audit): RedirectResponse
    {
        $definition = $this->catalog->findOrFail($type);
        $modelClass = $definition['model'];
        $record = $modelClass::query()->create($request->validated() + [
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);
        $this->dashboardCache->invalidate('innovation');

        $audit->record($request, "innovation.{$type}.created", 'innovation', [
            'record_id' => $record->id,
            'tahun' => $record->tahun,
            'periode' => $record->periode,
        ]);

        return back()->with('status', "Data {$definition['title']} berhasil ditambahkan.");
    }

    public function update(InnovationRecordRequest $request, string $type, int $record, AuditService $audit): RedirectResponse
    {
        $definition = $this->catalog->findOrFail($type);
        $modelClass = $definition['model'];
        $model = $modelClass::query()->findOrFail($record);
        $model->update($request->validated() + [
            'updated_by' => $request->user()->id,
        ]);
        $this->dashboardCache->invalidate('innovation');

        $audit->record($request, "innovation.{$type}.updated", 'innovation', [
            'record_id' => $model->id,
            'tahun' => $model->tahun,
            'periode' => $model->periode,
        ]);

        return back()->with('status', "Data {$definition['title']} berhasil diperbarui.");
    }

    public function destroy(Request $request, string $type, int $record, AuditService $audit): RedirectResponse
    {
        $definition = $this->catalog->findOrFail($type);
        $modelClass = $definition['model'];
        $model = $modelClass::query()->findOrFail($record);
        $context = [
            'record_id' => $model->id,
            'tahun' => $model->tahun,
            'periode' => $model->periode,
        ];
        $model->delete();
        $this->dashboardCache->invalidate('innovation');

        $audit->record($request, "innovation.{$type}.deleted", 'innovation', $context);

        return back()->with('status', "Data {$definition['title']} berhasil dihapus.");
    }

    public function exportExcel(Request $request, string $type, AuditService $audit, ReportExcelService $excel): StreamedResponse
    {
        $definition = $this->catalog->findOrFail($type);
        $selectedYear = $request->filled('year') ? (int) $request->validate(['year' => ['integer', 'min:2000', 'max:2100']])['year'] : null;
        $rows = $this->queryForExport($definition['model'], $selectedYear);

        $formats = collect($definition['numericFields'])->mapWithKeys(fn (string $field) => [$field => 'number'])->all();
        $sections = [[
            'title' => $definition['title'].($selectedYear ? " Tahun {$selectedYear}" : ''),
            'columns' => $definition['columns'],
            'formats' => $formats,
            'rows' => $rows,
        ]];

        $audit->record($request, "innovation.{$type}.exported_excel", 'innovation', ['year' => $selectedYear, 'rows' => $rows->count()]);

        $from = $selectedYear ? CarbonImmutable::create($selectedYear, 1, 1) : CarbonImmutable::today()->startOfYear();
        $to = $selectedYear ? CarbonImmutable::create($selectedYear, 12, 31) : CarbonImmutable::today();
        $filename = "inovasi-{$type}".($selectedYear ? "-{$selectedYear}" : '').'.xlsx';

        return response()->streamDownload(function () use ($excel, $sections, $definition, $from, $to, $filename): void {
            $excel->download($sections, 'Input Data Inovasi', $definition['title'], $from, $to, $filename);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function exportCsv(Request $request, string $type, AuditService $audit): StreamedResponse
    {
        $definition = $this->catalog->findOrFail($type);
        $selectedYear = $request->filled('year') ? (int) $request->validate(['year' => ['integer', 'min:2000', 'max:2100']])['year'] : null;
        $rows = $this->queryForExport($definition['model'], $selectedYear);

        $audit->record($request, "innovation.{$type}.exported_csv", 'innovation', ['year' => $selectedYear, 'rows' => $rows->count()]);

        $filename = "inovasi-{$type}".($selectedYear ? "-{$selectedYear}" : '').'.csv';
        $columns = $definition['columns'];

        return response()->streamDownload(function () use ($columns, $rows): void {
            $handle = fopen('php://output', 'wb');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, array_merge(['No'], array_values($columns)));
            foreach ($rows as $index => $row) {
                $line = [$index + 1];
                foreach (array_keys($columns) as $key) {
                    $value = data_get($row, $key);
                    $line[] = $value === null ? '' : $this->neutralizeCsvCell((string) $value);
                }
                fputcsv($handle, $line);
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    private function queryForExport(string $modelClass, ?int $selectedYear)
    {
        return $modelClass::query()
            ->when($selectedYear !== null, fn ($query) => $query->where('tahun', $selectedYear))
            ->orderBy('tahun')
            ->orderBy('id')
            ->get();
    }

    private function neutralizeCsvCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
