<?php

namespace App\Http\Controllers;

use App\Http\Requests\DashboardFilterRequest;
use App\Models\AntiCorruptionPerceptionSurvey;
use App\Models\CommunitySatisfactionSurvey;
use App\Models\NationalQualityIndicator;
use App\Models\ServiceQualityPerceptionSurvey;
use App\Services\AuditService;
use App\Services\DashboardSettingsService;
use App\Services\Simrs\DashboardService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(DashboardFilterRequest $request, DashboardService $dashboard, AuditService $audit, DashboardSettingsService $dashboardSettings): View
    {
        $displayMode = $request->validated('display_mode', 'today');
        [$from, $to] = $this->displayRange($request, $displayMode);
        abort_if($from->diffInDays($to) > config('simrs.date_range_max_days'), 422, 'Rentang tanggal terlalu besar.');
        try {
            $data = $dashboard->get(
                $from,
                $to,
                $request->user()->hasPermission('cashier.view'),
                $request->user()->hasPermission('service.view'),
            );
            $connected = true;
        } catch (\Throwable) {
            $connected = false;
            $data = ['registration' => null, 'inpatient' => null, 'payers' => collect()];
        }
        $audit->record($request, 'dashboard.view', 'dashboard', ['source_connected' => $connected, 'from' => $from->toDateString(), 'to' => $to->toDateString()]);
        $settings = $dashboardSettings->get();
        $period = 'range';
        $year = $to->year;
        $month = $to->month;
        try {
            $statistics = $dashboard->statistics($to, $period, $year, $month, $from, $to);
        } catch (\Throwable) {
            $statistics = ['period' => $period, 'year' => $year, 'month' => $month, 'series' => collect(), 'summary' => []];
            $connected = false;
        }
        $targets = $dashboardSettings->targetsFor(CarbonImmutable::create($year, $month, 1));
        $qualityIndicators = NationalQualityIndicator::query()
            ->whereDate('period', CarbonImmutable::create($year, $month, 1)->startOfMonth()->toDateString())
            ->orderBy('code')
            ->get();
        $satisfactionSurveys = CommunitySatisfactionSurvey::query()
            ->where('year', $year)
            ->orderBy('quarter')
            ->get();
        $serviceQualitySurveys = ServiceQualityPerceptionSurvey::query()
            ->where('year', $year)
            ->orderBy('quarter')
            ->get();
        $antiCorruptionSurveys = AntiCorruptionPerceptionSurvey::query()
            ->where('year', $year)
            ->orderBy('quarter')
            ->get();
        $dashboardInitialState = [
            'connected' => $connected,
            'statistics' => $statistics,
            'revenue' => collect($data['dailyRevenue'] ?? [])->values(),
            'targets' => $targets,
            'settings' => $settings,
            'filter' => [
                'displayMode' => $displayMode,
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'selectedMonth' => $from->format('Y-m'),
            ],
            'endpoints' => [
                'dashboard' => route('dashboard'),
                'data' => route('dashboard.data'),
                'target' => route('admin.dashboard-targets.update'),
                'serviceReports' => $request->user()->hasPermission('service.view') ? [
                    'ralan' => route('reports.show', ['pelayanan', 'rawat-jalan']),
                    'ranap' => route('reports.show', ['pelayanan', 'rawat-inap']),
                    'igd' => route('reports.show', ['pelayanan', 'igd']),
                ] : [],
            ],
            'capabilities' => [
                'manageTargets' => $request->user()->hasPermission('admin.manage'),
                'viewServiceReports' => $request->user()->hasPermission('service.view'),
                'viewFinancial' => $request->user()->hasPermission('cashier.view'),
            ],
        ];

        return view('dashboard', compact('dashboardInitialState', 'qualityIndicators', 'satisfactionSurveys', 'serviceQualitySurveys', 'antiCorruptionSurveys', 'year', 'month'));
    }

    public function data(DashboardFilterRequest $request, DashboardService $dashboard): JsonResponse
    {
        $today = now()->toDateString();
        $from = CarbonImmutable::parse($request->validated('from', $today));
        $to = CarbonImmutable::parse($request->validated('to', $today));
        abort_if($from->diffInDays($to) > config('simrs.date_range_max_days'), 422, 'Rentang tanggal terlalu besar.');

        $period = $request->validated('period', 'monthly');
        $year = (int) $request->validated('year', $to->year);
        $month = (int) $request->validated('month', $to->month);
        $statistics = $dashboard->statistics($to, $period, $year, $month, $period === 'range' ? $from : null, $period === 'range' ? $to : null);
        $targets = app(DashboardSettingsService::class)->targetsFor(CarbonImmutable::create($year, $month, 1));

        return response()->json([
            ...$statistics,
            'targets' => $targets,
        ]);
    }

    private function displayRange(DashboardFilterRequest $request, string $displayMode): array
    {
        $today = CarbonImmutable::today();

        if ($displayMode === 'month') {
            $selectedMonth = CarbonImmutable::createFromFormat('!Y-m', $request->validated('selected_month', $today->format('Y-m')))->startOfMonth();

            return [$selectedMonth, $selectedMonth->endOfMonth()];
        }

        if ($displayMode === 'range') {
            return [
                CarbonImmutable::parse($request->validated('from', $today->toDateString())),
                CarbonImmutable::parse($request->validated('to', $today->toDateString())),
            ];
        }

        $monthRanges = ['months_3' => 3, 'months_6' => 6, 'months_9' => 9];
        if (isset($monthRanges[$displayMode])) {
            return [
                $today->startOfMonth()->subMonths($monthRanges[$displayMode] - 1),
                $today,
            ];
        }

        return [$today, $today];
    }
}
