<?php

namespace App\Http\Controllers;

use App\Http\Requests\ServiceQualityPerceptionSurveyRequest;
use App\Models\ServiceQualityPerceptionSurvey;
use App\Services\AuditService;
use App\Services\DashboardCacheService;
use App\Services\QualityManagementPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ServiceQualityPerceptionSurveyController extends Controller
{
    public function index(Request $request, QualityManagementPresenter $presenter, DashboardCacheService $dashboardCache): View
    {
        abort_unless($request->user()->hasPermission('quality-indicator.manage'), 403);
        $validated = $request->validate(['year' => ['nullable', 'integer', 'min:2000', 'max:2100']]);
        $year = (int) ($validated['year'] ?? now()->year);
        $state = $dashboardCache->remember('quality', "spkp:{$year}", function () use ($presenter, $year): array {
            $surveys = ServiceQualityPerceptionSurvey::query()->where('year', $year)->orderBy('quarter')->get();

            return $presenter->survey($surveys, $year, 'spkp');
        });

        return view('quality-indicators.spkp', ['qualityManagementState' => $state + ['csrf' => csrf_token(), 'errors' => session('errors')?->all() ?? [], 'oldInput' => old(), 'oldRecordId' => old('_record_id')]]);
    }

    public function store(ServiceQualityPerceptionSurveyRequest $request, AuditService $audit, DashboardCacheService $dashboardCache): RedirectResponse
    {
        $survey = ServiceQualityPerceptionSurvey::query()->create($request->validated() + [
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);
        $dashboardCache->invalidate('quality');
        $audit->record($request, 'spkp.created', 'quality', $this->context($survey));

        return back()->with('status', 'Survei Persepsi Kualitas Pelayanan berhasil disimpan.');
    }

    public function update(ServiceQualityPerceptionSurveyRequest $request, ServiceQualityPerceptionSurvey $spkpSurvey, AuditService $audit, DashboardCacheService $dashboardCache): RedirectResponse
    {
        $spkpSurvey->update($request->validated() + ['updated_by' => $request->user()->id]);
        $dashboardCache->invalidate('quality');
        $audit->record($request, 'spkp.updated', 'quality', $this->context($spkpSurvey));

        return back()->with('status', 'Survei Persepsi Kualitas Pelayanan berhasil diperbarui.');
    }

    public function destroy(Request $request, ServiceQualityPerceptionSurvey $spkpSurvey, AuditService $audit, DashboardCacheService $dashboardCache): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('quality-indicator.manage'), 403);
        $context = $this->context($spkpSurvey);
        $spkpSurvey->delete();
        $dashboardCache->invalidate('quality');
        $audit->record($request, 'spkp.deleted', 'quality', $context);

        return back()->with('status', 'Survei Persepsi Kualitas Pelayanan berhasil dihapus.');
    }

    private function context(ServiceQualityPerceptionSurvey $survey): array
    {
        return [
            'survey_id' => $survey->id,
            'year' => $survey->year,
            'quarter' => $survey->quarter,
            'achievement_100' => (float) $survey->achievement_100,
            'achievement_4' => $survey->achievement_4,
        ];
    }
}
