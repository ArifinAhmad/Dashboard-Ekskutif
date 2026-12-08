<?php

namespace App\Http\Controllers;

use App\Http\Requests\CommunitySatisfactionSurveyRequest;
use App\Models\CommunitySatisfactionSurvey;
use App\Services\AuditService;
use App\Services\DashboardCacheService;
use App\Services\QualityManagementPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CommunitySatisfactionSurveyController extends Controller
{
    public function index(Request $request, QualityManagementPresenter $presenter, DashboardCacheService $dashboardCache): View
    {
        abort_unless($request->user()->hasPermission('quality-indicator.manage'), 403);
        $validated = $request->validate(['year' => ['nullable', 'integer', 'min:2000', 'max:2100']]);
        $year = (int) ($validated['year'] ?? now()->year);
        $state = $dashboardCache->remember('quality', "ikm:{$year}", function () use ($presenter, $year): array {
            $satisfactionSurveys = CommunitySatisfactionSurvey::query()->where('year', $year)->orderBy('quarter')->get();

            return $presenter->survey($satisfactionSurveys, $year, 'ikm');
        });

        return view('quality-indicators.satisfaction', ['qualityManagementState' => $state + ['csrf' => csrf_token(), 'errors' => session('errors')?->all() ?? [], 'oldInput' => old(), 'oldRecordId' => old('_record_id')]]);
    }

    public function store(CommunitySatisfactionSurveyRequest $request, AuditService $audit, DashboardCacheService $dashboardCache): RedirectResponse
    {
        $survey = CommunitySatisfactionSurvey::query()->create($request->validated() + [
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);
        $dashboardCache->invalidate('quality');
        $audit->record($request, 'community_satisfaction.created', 'quality', $this->context($survey));

        return back()->with('status', 'Survei Kepuasan Masyarakat berhasil disimpan.');
    }

    public function update(CommunitySatisfactionSurveyRequest $request, CommunitySatisfactionSurvey $satisfactionSurvey, AuditService $audit, DashboardCacheService $dashboardCache): RedirectResponse
    {
        $satisfactionSurvey->update($request->validated() + ['updated_by' => $request->user()->id]);
        $dashboardCache->invalidate('quality');
        $audit->record($request, 'community_satisfaction.updated', 'quality', $this->context($satisfactionSurvey));

        return back()->with('status', 'Survei Kepuasan Masyarakat berhasil diperbarui.');
    }

    public function destroy(Request $request, CommunitySatisfactionSurvey $satisfactionSurvey, AuditService $audit, DashboardCacheService $dashboardCache): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('quality-indicator.manage'), 403);
        $context = $this->context($satisfactionSurvey);
        $satisfactionSurvey->delete();
        $dashboardCache->invalidate('quality');
        $audit->record($request, 'community_satisfaction.deleted', 'quality', $context);

        return back()->with('status', 'Survei Kepuasan Masyarakat berhasil dihapus.');
    }

    private function context(CommunitySatisfactionSurvey $survey): array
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
