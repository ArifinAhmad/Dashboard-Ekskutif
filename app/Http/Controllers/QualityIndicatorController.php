<?php

namespace App\Http\Controllers;

use App\Http\Requests\QualityIndicatorRequest;
use App\Models\NationalQualityIndicator;
use App\Services\AuditService;
use App\Services\DashboardCacheService;
use App\Services\QualityManagementPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QualityIndicatorController extends Controller
{
    public function index(Request $request, QualityManagementPresenter $presenter, DashboardCacheService $dashboardCache): View
    {
        abort_unless($request->user()->hasPermission('quality-indicator.manage'), 403);
        $validated = $request->validate(['period' => ['nullable', 'date_format:Y-m']]);
        $period = CarbonImmutable::createFromFormat('!Y-m', $validated['period'] ?? now()->format('Y-m'))->startOfMonth();
        $state = $dashboardCache->remember('quality', 'imn:'.$period->format('Y-m'), function () use ($period, $presenter): array {
            $indicators = NationalQualityIndicator::query()
                ->whereDate('period', $period->toDateString())
                ->orderBy('code')
                ->get();

            return $presenter->indicator($indicators, $period->format('Y-m'));
        });

        return view('quality-indicators.index', ['qualityManagementState' => $state + ['csrf' => csrf_token(), 'errors' => session('errors')?->all() ?? [], 'oldInput' => old(), 'oldRecordId' => old('_record_id')]]);
    }

    public function store(QualityIndicatorRequest $request, AuditService $audit, DashboardCacheService $dashboardCache): RedirectResponse
    {
        $indicator = NationalQualityIndicator::query()->create($this->attributes($request) + [
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);
        $dashboardCache->invalidate('quality');
        $audit->record($request, 'quality_indicator.created', 'quality', ['indicator_id' => $indicator->id, 'code' => $indicator->code, 'period' => $indicator->period->format('Y-m')]);

        return back()->with('status', 'Indikator Mutu Nasional berhasil ditambahkan.');
    }

    public function update(QualityIndicatorRequest $request, NationalQualityIndicator $qualityIndicator, AuditService $audit, DashboardCacheService $dashboardCache): RedirectResponse
    {
        $qualityIndicator->update($this->attributes($request) + ['updated_by' => $request->user()->id]);
        $dashboardCache->invalidate('quality');
        $audit->record($request, 'quality_indicator.updated', 'quality', ['indicator_id' => $qualityIndicator->id, 'code' => $qualityIndicator->code, 'period' => $qualityIndicator->period->format('Y-m')]);

        return back()->with('status', 'Indikator Mutu Nasional berhasil diperbarui.');
    }

    public function destroy(Request $request, NationalQualityIndicator $qualityIndicator, AuditService $audit, DashboardCacheService $dashboardCache): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('quality-indicator.manage'), 403);
        $context = ['indicator_id' => $qualityIndicator->id, 'code' => $qualityIndicator->code, 'period' => $qualityIndicator->period->format('Y-m')];
        $qualityIndicator->delete();
        $dashboardCache->invalidate('quality');
        $audit->record($request, 'quality_indicator.deleted', 'quality', $context);

        return back()->with('status', 'Indikator Mutu Nasional berhasil dihapus.');
    }

    private function attributes(QualityIndicatorRequest $request): array
    {
        return [
            ...$request->safe()->except('period'),
            'period' => CarbonImmutable::createFromFormat('!Y-m', $request->validated('period'))->startOfMonth()->toDateString(),
        ];
    }
}
