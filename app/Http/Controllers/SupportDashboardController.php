<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportFilterRequest;
use App\Services\AuditService;
use App\Services\SupportOverviewService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class SupportDashboardController extends Controller
{
    public function __invoke(ReportFilterRequest $request, SupportOverviewService $overview, AuditService $audit): View|JsonResponse
    {
        $user = $request->user();
        $canPharmacy = $user->hasPermission('pharmacy.view');
        $canService = $user->hasPermission('service.view');
        abort_unless($canPharmacy || $canService, 403);

        $today = CarbonImmutable::today()->toDateString();
        $from = CarbonImmutable::parse($request->validated('from', $today));
        $to = CarbonImmutable::parse($request->validated('to', $today));
        abort_if($from->diffInDays($to) > config('simrs.date_range_max_days'), 422, 'Rentang tanggal terlalu besar.');

        $payload = $overview->get($from, $to, $canPharmacy, $canService, $request->boolean('refresh'));

        $audit->record($request, 'support.dashboard.view', 'support', ['from' => $from->toDateString(), 'to' => $to->toDateString()]);

        $state = [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'cards' => $payload['cards'],
            'topMedicines' => $payload['topMedicines'],
            'cache' => $payload['cache'] ?? ['store' => 'file', 'hit' => false, 'stale' => false],
            'showUrl' => route('support.dashboard'),
        ];

        if ($request->wantsJson()) {
            return response()->json($state);
        }

        return view('support.dashboard', ['supportInitialState' => $state]);
    }
}
