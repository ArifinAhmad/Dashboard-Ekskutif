<?php

namespace App\Http\Controllers;

use App\Http\Requests\ComplaintManagementReportRequest;
use App\Models\ComplaintManagementReport;
use App\Services\AuditService;
use App\Services\DashboardCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ComplaintManagementReportController extends Controller
{
    public function index(Request $request, DashboardCacheService $dashboardCache): View
    {
        abort_unless($request->user()->hasPermission('quality-indicator.manage'), 403);
        $validated = $request->validate(['year' => ['nullable', 'integer', 'min:2000', 'max:2100']]);
        $year = (int) ($validated['year'] ?? now()->year);
        $initialReports = $dashboardCache->remember('quality', "upp-list:{$year}", function () use ($year): array {
            return ComplaintManagementReport::query()
                ->where('year', $year)
                ->orderBy('quarter')
                ->get()
                ->map(fn (ComplaintManagementReport $report) => $this->payload($report))
                ->values()
                ->all();
        });
        $uppInitialState = [
            'initialYear' => $year,
            'initialReports' => $initialReports,
            'endpoints' => [
                'data' => route('quality-indicators.upp.data'),
                'store' => route('quality-indicators.upp.store'),
                'update' => route('quality-indicators.upp.update', ['uppReport' => '__ID__']),
                'destroy' => route('quality-indicators.upp.destroy', ['uppReport' => '__ID__']),
            ],
        ];

        return view('quality-indicators.upp', compact('year', 'uppInitialState'));
    }

    public function store(ComplaintManagementReportRequest $request, AuditService $audit, DashboardCacheService $dashboardCache): RedirectResponse|JsonResponse
    {
        $report = ComplaintManagementReport::query()->create($request->validated() + [
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);
        $dashboardCache->invalidate('quality');
        $audit->record($request, 'upp.created', 'quality', $this->context($report));

        return $this->savedResponse($request, $report, 'Data Unit Pengelolaan Pengaduan berhasil disimpan.');
    }

    public function update(ComplaintManagementReportRequest $request, ComplaintManagementReport $uppReport, AuditService $audit, DashboardCacheService $dashboardCache): RedirectResponse|JsonResponse
    {
        $uppReport->update($request->validated() + ['updated_by' => $request->user()->id]);
        $dashboardCache->invalidate('quality');
        $audit->record($request, 'upp.updated', 'quality', $this->context($uppReport));

        return $this->savedResponse($request, $uppReport, 'Data Unit Pengelolaan Pengaduan berhasil diperbarui.');
    }

    public function destroy(Request $request, ComplaintManagementReport $uppReport, AuditService $audit, DashboardCacheService $dashboardCache): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->hasPermission('quality-indicator.manage'), 403);
        $context = $this->context($uppReport);
        $year = $uppReport->year;
        $uppReport->delete();
        $dashboardCache->invalidate('quality');
        $audit->record($request, 'upp.deleted', 'quality', $context);

        if ($request->expectsJson()) {
            $reports = ComplaintManagementReport::query()->where('year', $year)->orderBy('quarter')->get();

            return response()->json([
                'message' => 'Data Unit Pengelolaan Pengaduan berhasil dihapus.',
                'reports' => $reports->map(fn (ComplaintManagementReport $report) => $this->payload($report))->values(),
                'count' => $reports->count(),
            ]);
        }

        return back()->with('status', 'Data Unit Pengelolaan Pengaduan berhasil dihapus.');
    }

    private function context(ComplaintManagementReport $report): array
    {
        return [
            'report_id' => $report->id,
            'year' => $report->year,
            'quarter' => $report->quarter,
            'complaint_type_total' => $report->complaint_type_total,
            'destination_total' => $report->destination_total,
            'media_total' => $report->media_total,
            'follow_up_total' => $report->follow_up_total,
        ];
    }

    public function data(Request $request, DashboardCacheService $dashboardCache): JsonResponse
    {
        abort_unless($request->user()->hasPermission('quality-indicator.manage'), 403);
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'quarter' => ['nullable', 'integer', 'in:1,2,3,4'],
        ]);
        $year = (int) $validated['year'];
        $reports = collect($dashboardCache->remember('quality', "upp-list:{$year}", function () use ($year): array {
            return ComplaintManagementReport::query()
                ->where('year', $year)
                ->orderBy('quarter')
                ->get()
                ->map(fn (ComplaintManagementReport $report) => $this->payload($report))
                ->values()
                ->all();
        }));
        $selected = isset($validated['quarter']) ? $reports->firstWhere('quarter', (int) $validated['quarter']) : null;

        return response()->json([
            'report' => $selected,
            'reports' => $reports->values(),
            'count' => $reports->count(),
        ]);
    }

    private function savedResponse(ComplaintManagementReportRequest $request, ComplaintManagementReport $report, string $message): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            $reports = ComplaintManagementReport::query()->where('year', $report->year)->orderBy('quarter')->get();

            return response()->json([
                'message' => $message,
                'report' => $this->payload($report->fresh()),
                'reports' => $reports->map(fn (ComplaintManagementReport $item) => $this->payload($item))->values(),
                'count' => $reports->count(),
            ], $report->wasRecentlyCreated ? 201 : 200);
        }

        return back()->with('status', $message);
    }

    private function payload(ComplaintManagementReport $report): array
    {
        return [
            'id' => $report->id,
            'year' => $report->year,
            'quarter' => $report->quarter,
            'period_label' => $report->period_label,
            ...$report->only(ComplaintManagementReport::DETAIL_FIELDS),
            'complaint_type_total' => $report->complaint_type_total,
            'destination_total' => $report->destination_total,
            'media_total' => $report->media_total,
            'follow_up_total' => $report->follow_up_total,
        ];
    }
}
