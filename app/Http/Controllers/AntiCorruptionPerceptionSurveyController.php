<?php

namespace App\Http\Controllers;

use App\Http\Requests\AntiCorruptionPerceptionSurveyRequest;
use App\Models\AntiCorruptionPerceptionSurvey;
use App\Services\AuditService;
use App\Services\QualityManagementPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AntiCorruptionPerceptionSurveyController extends Controller
{
    public function index(Request $request, QualityManagementPresenter $presenter): View
    {
        abort_unless($request->user()->hasPermission('quality-indicator.manage'), 403);
        $validated = $request->validate(['year' => ['nullable', 'integer', 'min:2000', 'max:2100']]);
        $year = (int) ($validated['year'] ?? now()->year);
        $surveys = AntiCorruptionPerceptionSurvey::query()->where('year', $year)->orderBy('quarter')->get();

        return view('quality-indicators.spak', ['qualityManagementState' => $presenter->survey($surveys, $year, 'spak') + ['csrf' => csrf_token(), 'errors' => session('errors')?->all() ?? [], 'oldInput' => old(), 'oldRecordId' => old('_record_id')]]);
    }

    public function store(AntiCorruptionPerceptionSurveyRequest $request, AuditService $audit): RedirectResponse
    {
        $survey = AntiCorruptionPerceptionSurvey::query()->create($request->validated() + [
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);
        $audit->record($request, 'spak.created', 'quality', $this->context($survey));

        return back()->with('status', 'Survei Persepsi Anti Korupsi berhasil disimpan.');
    }

    public function update(AntiCorruptionPerceptionSurveyRequest $request, AntiCorruptionPerceptionSurvey $spakSurvey, AuditService $audit): RedirectResponse
    {
        $spakSurvey->update($request->validated() + ['updated_by' => $request->user()->id]);
        $audit->record($request, 'spak.updated', 'quality', $this->context($spakSurvey));

        return back()->with('status', 'Survei Persepsi Anti Korupsi berhasil diperbarui.');
    }

    public function destroy(Request $request, AntiCorruptionPerceptionSurvey $spakSurvey, AuditService $audit): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('quality-indicator.manage'), 403);
        $context = $this->context($spakSurvey);
        $spakSurvey->delete();
        $audit->record($request, 'spak.deleted', 'quality', $context);

        return back()->with('status', 'Survei Persepsi Anti Korupsi berhasil dihapus.');
    }

    private function context(AntiCorruptionPerceptionSurvey $survey): array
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
