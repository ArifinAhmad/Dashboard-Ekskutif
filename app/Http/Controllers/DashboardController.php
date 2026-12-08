<?php

namespace App\Http\Controllers;

use App\Http\Requests\DashboardFilterRequest;
use App\Models\AntiCorruptionPerceptionSurvey;
use App\Models\CommunitySatisfactionSurvey;
use App\Models\ComplaintManagementReport;
use App\Models\InovasiLaporBudir;
use App\Models\InovasiMutiaraSukma;
use App\Models\InovasiPgts;
use App\Models\InovasiPojokHealing;
use App\Models\InovasiSiDoireg;
use App\Models\NationalQualityIndicator;
use App\Models\ServiceQualityPerceptionSurvey;
use App\Services\AuditService;
use App\Services\DashboardCacheService;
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

        $connected = true;
        try {
            $data = $dashboard->get(
                $from,
                $to,
                $request->user()->hasPermission('cashier.view'),
                $request->user()->hasPermission('service.view'),
                true,
            );
        } catch (\Throwable $exception) {
            report($exception);
            $data = ['dailyRevenue' => collect()];
        }

        $settings = $dashboardSettings->get();
        $period = $displayMode === 'week' ? 'weekly' : 'range';
        $year = $to->year;
        $month = $to->month;
        try {
            $statistics = $dashboard->statistics($to, $period, $year, $month, $from, $to, false);
        } catch (\Throwable $exception) {
            report($exception);
            $statistics = ['period' => $period, 'year' => $year, 'month' => $month, 'series' => collect(), 'summary' => []];
            $connected = false;
        }
        $audit->record($request, 'dashboard.view', 'dashboard', ['source_connected' => $connected, 'from' => $from->toDateString(), 'to' => $to->toDateString()]);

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

        $canManageQuality = $request->user()->hasPermission('quality-indicator.manage');
        $canManageInnovations = $request->user()->hasPermission('innovation.manage') || $canManageQuality;

        $dashboardInitialState = [
            'connected' => $connected,
            'statistics' => $statistics,
            'revenue' => collect($data['dailyRevenue'] ?? [])->values(),
            'targets' => $targets,
            'settings' => $settings,
            'upp' => $this->uppPayload($year, $canManageQuality),
            'innovations' => $this->innovationsPayload($canManageInnovations),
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
                'manageQuality' => $canManageQuality,
                'manageInnovations' => $canManageInnovations,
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
        $passRange = in_array($period, ['range'], true);
        $statistics = $dashboard->statistics($to, $period, $year, $month, $passRange ? $from : null, $passRange ? $to : null, false);
        $targets = app(DashboardSettingsService::class)->targetsFor(CarbonImmutable::create($year, $month, 1));

        return response()->json([
            ...$statistics,
            'targets' => $targets,
        ]);
    }

    private function displayRange(DashboardFilterRequest $request, string $displayMode): array
    {
        $today = CarbonImmutable::today();

        if ($displayMode === 'week') {
            return [$today->subDays(6), $today];
        }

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

    /**
     * @return array<string, mixed>
     */
    private function uppPayload(int $year, bool $canManage): array
    {
        return app(DashboardCacheService::class)->remember('quality', "dashboard-upp:{$year}:m".(int) $canManage, function () use ($year, $canManage): array {
            $reports = ComplaintManagementReport::query()->where('year', $year)->orderBy('quarter')->get();
            $displayYear = $year;

            if ($reports->isEmpty()) {
                $latestYear = ComplaintManagementReport::query()->max('year');
                if ($latestYear) {
                    $displayYear = (int) $latestYear;
                    $reports = ComplaintManagementReport::query()->where('year', $displayYear)->orderBy('quarter')->get();
                }
            }

            $totalComplaintType = (int) $reports->sum('complaint_type_total');
            $totalDestination = (int) $reports->sum('destination_total');
            $totalMedia = (int) $reports->sum('media_total');
            $totalRequired = (int) $reports->sum('follow_up_required');
            $totalProcessing = (int) $reports->sum('follow_up_processing');
            $totalCompleted = (int) $reports->sum('follow_up_completed');
            $completionRate = $totalRequired > 0 ? round(($totalCompleted / $totalRequired) * 100, 1) : 0.0;

            return [
                'year' => $displayYear,
                'manageUrl' => $canManage ? route('quality-indicators.upp.index', ['year' => $displayYear]) : null,
                'summary' => [
                    'complaintTypes' => $totalComplaintType,
                    'destinations' => $totalDestination,
                    'media' => $totalMedia,
                    'followUpRequired' => $totalRequired,
                    'followUpProcessing' => $totalProcessing,
                    'followUpCompleted' => $totalCompleted,
                    'completionRate' => $completionRate,
                ],
                'quarters' => $reports->map(fn (ComplaintManagementReport $row): array => [
                    'label' => $row->period_label,
                    'service_complaints' => $row->service_complaints,
                    'whistleblowing_system' => $row->whistleblowing_system,
                    'gratification_control' => $row->gratification_control,
                    'conflict_of_interest' => $row->conflict_of_interest,
                    'destination_service' => $row->destination_service,
                    'destination_support' => $row->destination_support,
                    'destination_administration' => $row->destination_administration,
                    'follow_up_required' => $row->follow_up_required,
                    'follow_up_processing' => $row->follow_up_processing,
                    'follow_up_completed' => $row->follow_up_completed,
                    'complaint_type_total' => $row->complaint_type_total,
                ])->values()->all(),
                'mediaBreakdown' => [
                    ['label' => 'Kotak Saran', 'total' => (int) $reports->sum('media_suggestion_box')],
                    ['label' => 'Langsung', 'total' => (int) $reports->sum('media_direct')],
                    ['label' => 'Medsos PPID', 'total' => (int) $reports->sum('media_ppid_social')],
                    ['label' => 'Link UPP', 'total' => (int) $reports->sum('media_upp_link')],
                    ['label' => 'WhatsApp', 'total' => (int) $reports->sum('media_whatsapp')],
                    ['label' => 'Mobile JKN', 'total' => (int) $reports->sum('media_jkn_mobile')],
                    ['label' => 'Google Review', 'total' => (int) $reports->sum('media_google_review')],
                    ['label' => 'SP4N-LAPOR', 'total' => (int) $reports->sum('media_sp4n_lapor')],
                    ['label' => 'QR WBS', 'total' => (int) $reports->sum('media_qr_wbs')],
                ],
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function innovationsPayload(bool $canManage): array
    {
        return app(DashboardCacheService::class)->remember('innovation', 'dashboard-summary:m'.(int) $canManage, function () use ($canManage): array {
            $periodLabel = static fn (int $tahun, string $periode): string => $periode === 'Tahunan' ? (string) $tahun : "{$periode} {$tahun}";

            $pojok = InovasiPojokHealing::query()->orderBy('tahun')->orderBy('id')->get();
            $pgts = InovasiPgts::query()->orderBy('tahun')->orderBy('id')->get();
            $mutiara = InovasiMutiaraSukma::query()->orderBy('tahun')->orderBy('id')->get();
            $budir = InovasiLaporBudir::query()->orderBy('tahun')->orderBy('id')->get();
            $doireg = InovasiSiDoireg::query()->orderBy('tahun')->orderBy('id')->get();

            return [
                'manageUrl' => $canManage ? route('innovations.index', 'pojok-healing') : null,
                'modules' => [
                    [
                        'slug' => 'pojok-healing',
                        'label' => 'Pojok Healing',
                        'title' => 'Inovasi Pojok Healing',
                        'primaryMetric' => 'Total Sasaran',
                        'primaryValue' => (int) $pojok->sum('jumlah_sasaran'),
                        'secondaryText' => number_format((int) $pojok->sum('jumlah_kegiatan'), 0, ',', '.').' kegiatan · P '.number_format((int) $pojok->sum('jk_perempuan'), 0, ',', '.').' / L '.number_format((int) $pojok->sum('jk_laki_laki'), 0, ',', '.'),
                        'manageUrl' => $canManage ? route('innovations.index', 'pojok-healing') : null,
                        'categories' => $pojok->map(fn ($r) => $periodLabel($r->tahun, $r->periode))->values()->all(),
                        'series' => [
                            ['name' => 'Jumlah Sasaran', 'data' => $pojok->pluck('jumlah_sasaran')->map(fn ($v) => (int) $v)->values()->all()],
                            ['name' => 'Perempuan', 'data' => $pojok->pluck('jk_perempuan')->map(fn ($v) => (int) $v)->values()->all()],
                            ['name' => 'Laki-Laki', 'data' => $pojok->pluck('jk_laki_laki')->map(fn ($v) => (int) $v)->values()->all()],
                        ],
                    ],
                    [
                        'slug' => 'pgts',
                        'label' => 'PGTS',
                        'title' => 'Psikolog Goes To School (PGTS)',
                        'primaryMetric' => 'Total Siswa Dilayani',
                        'primaryValue' => (int) $pgts->sum('total_siswa'),
                        'secondaryText' => number_format((int) $pgts->sum('jumlah_sekolah'), 0, ',', '.').' sekolah terdata',
                        'manageUrl' => $canManage ? route('innovations.index', 'pgts') : null,
                        'categories' => $pgts->map(fn ($r) => $periodLabel($r->tahun, $r->periode))->values()->all(),
                        'series' => [
                            ['name' => 'Total Siswa', 'data' => $pgts->pluck('total_siswa')->map(fn ($v) => (int) $v)->values()->all()],
                            ['name' => 'Jumlah Sekolah', 'data' => $pgts->pluck('jumlah_sekolah')->map(fn ($v) => (int) ($v ?? 0))->values()->all()],
                        ],
                    ],
                    [
                        'slug' => 'mutiara-sukma',
                        'label' => 'Mutiara Sukma',
                        'title' => 'Aplikasi Mutiara Sukma',
                        'primaryMetric' => 'Penggunaan Aplikasi',
                        'primaryValue' => (int) $mutiara->sum('penggunaan_aplikasi'),
                        'secondaryText' => 'Pendaftaran Online: '.number_format((int) $mutiara->sum('penggunaan_pendaftaran_online'), 0, ',', '.'),
                        'manageUrl' => $canManage ? route('innovations.index', 'mutiara-sukma') : null,
                        'categories' => $mutiara->map(fn ($r) => $periodLabel($r->tahun, $r->periode))->values()->all(),
                        'series' => [
                            ['name' => 'Penggunaan Aplikasi', 'data' => $mutiara->pluck('penggunaan_aplikasi')->map(fn ($v) => (int) $v)->values()->all()],
                            ['name' => 'Pendaftaran Online', 'data' => $mutiara->pluck('penggunaan_pendaftaran_online')->map(fn ($v) => (int) $v)->values()->all()],
                        ],
                    ],
                    [
                        'slug' => 'lapor-budir',
                        'label' => 'Lapor Budir',
                        'title' => 'Fitur Lapor Budir Mutiara Sukma',
                        'primaryMetric' => 'Penggunaan Lapor Budir',
                        'primaryValue' => (int) $budir->sum('penggunaan_lapor_budir'),
                        'secondaryText' => $budir->count().' periode tercatat',
                        'manageUrl' => $canManage ? route('innovations.index', 'lapor-budir') : null,
                        'categories' => $budir->map(fn ($r) => $periodLabel($r->tahun, $r->periode))->values()->all(),
                        'series' => [
                            ['name' => 'Penggunaan Lapor Budir', 'data' => $budir->pluck('penggunaan_lapor_budir')->map(fn ($v) => (int) $v)->values()->all()],
                        ],
                    ],
                    [
                        'slug' => 'si-doireg',
                        'label' => 'SI DOIREG',
                        'title' => 'SI DOIREG',
                        'primaryMetric' => 'Total Pengakses',
                        'primaryValue' => (int) $doireg->sum('total_pengakses'),
                        'secondaryText' => number_format((int) $doireg->sum('total_produk_hukum'), 0, ',', '.').' produk hukum',
                        'manageUrl' => $canManage ? route('innovations.index', 'si-doireg') : null,
                        'categories' => $doireg->map(fn ($r) => $periodLabel($r->tahun, $r->periode))->values()->all(),
                        'series' => [
                            ['name' => 'Total Pengakses', 'data' => $doireg->pluck('total_pengakses')->map(fn ($v) => (int) $v)->values()->all()],
                            ['name' => 'Total Produk Hukum', 'data' => $doireg->pluck('total_produk_hukum')->map(fn ($v) => (int) $v)->values()->all()],
                        ],
                    ],
                ],
            ];
        });
    }
}
