<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportFilterRequest;
use App\Services\AuditService;
use App\Services\Simrs\ReportManager;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

class SupportDashboardController extends Controller
{
    public function __invoke(ReportFilterRequest $request, ReportManager $reports, AuditService $audit): View
    {
        $user = $request->user();
        abort_unless($user->hasPermission('pharmacy.view') || $user->hasPermission('service.view'), 403);
        $today = now()->toDateString();
        $from = CarbonImmutable::parse($request->validated('from', now()->subDays(29)->toDateString()));
        $to = CarbonImmutable::parse($request->validated('to', $today));
        abort_if($from->diffInDays($to) > config('simrs.date_range_max_days'), 422, 'Rentang tanggal terlalu besar.');

        $catalog = collect(config('reports.farmasi.reports', []))->keys()
            ->map(fn (string $report) => ['module' => 'farmasi', 'report' => $report, 'permission' => 'pharmacy.view'])
            ->merge([
                ['module' => 'pelayanan', 'report' => 'laboratorium', 'permission' => 'service.view'],
            ])->filter(fn ($item) => $user->hasPermission($item['permission']))->map(function (array $item) use ($reports, $from, $to) {
                $config = config("reports.{$item['module']}.reports.{$item['report']}");
                try {
                    $result = $reports->get($item['module'], $item['report'], $from, $to);
                    $summary = collect($result['summary'] ?? [])->map(fn ($value, $label) => ['label' => $label, 'value' => (float) $value])->values();
                    $highlight = collect($result['sections'] ?? [])->first();
                    $columns = array_keys($highlight['columns'] ?? []);
                    $formats = $highlight['formats'] ?? [];
                    $labelKey = collect($columns)->first(fn ($key) => ! in_array($formats[$key] ?? null, ['number', 'currency'], true));
                    $numericKeys = collect($columns)->filter(fn ($key) => in_array($formats[$key] ?? null, ['number', 'currency'], true));
                    $valueKey = $item['module'] === 'farmasi' && $item['report'] === 'pemberian-obat' && $numericKeys->contains('jumlah')
                        ? 'jumlah'
                        : (collect(['total', 'jumlah', 'stok', 'nilai_aset', 'saat_ini', 'sisa', 'total_stok'])->first(fn ($key) => $numericKeys->contains($key)) ?? $numericKeys->first());
                    $topRows = collect($highlight['rows'] ?? [])->sortByDesc(fn ($row) => (float) data_get($row, $valueKey, 0))->take(10)->map(function ($row) use ($labelKey, $valueKey) {
                        return ['label' => (string) data_get($row, $labelKey, '-'), 'value' => (float) data_get($row, $valueKey, 0)];
                    })->values();

                    return [...$item, 'label' => $config['label'], 'href' => route('reports.show', [$item['module'], $item['report'], 'from' => $from->toDateString(), 'to' => $to->toDateString()]), 'summary' => $summary, 'topRows' => $topRows, 'chartTitle' => $highlight['title'] ?? $config['label'], 'chartFormat' => $formats[$valueKey] ?? 'number', 'available' => true];
                } catch (\Throwable) {
                    return [...$item, 'label' => $config['label'], 'href' => route('reports.show', [$item['module'], $item['report']]), 'summary' => [], 'topRows' => [], 'chartTitle' => $config['label'], 'chartFormat' => 'number', 'available' => false];
                }
            })->values();
        $medicineCard = $catalog->firstWhere('report', 'pemberian-obat');
        $topMedicines = collect($medicineCard['topRows'] ?? [])->map(fn ($row) => [
            'label' => $row['label'],
            'value' => (float) $row['value'],
        ])->values();

        $audit->record($request, 'support.dashboard.view', 'support', ['from' => $from->toDateString(), 'to' => $to->toDateString()]);

        return view('support.dashboard', ['supportInitialState' => [
            'from' => $from->toDateString(), 'to' => $to->toDateString(), 'cards' => $catalog,
            'topMedicines' => $topMedicines,
            'showUrl' => route('support.dashboard'),
        ]]);
    }
}
