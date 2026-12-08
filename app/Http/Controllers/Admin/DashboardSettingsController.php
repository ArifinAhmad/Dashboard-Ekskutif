<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateDashboardSettingsRequest;
use App\Http\Requests\UpdateDashboardTargetRequest;
use App\Services\AuditService;
use App\Services\DashboardSettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardSettingsController extends Controller
{
    public function edit(Request $request, DashboardSettingsService $settings): View
    {
        abort_unless($request->user()->hasPermission('admin.manage'), 403);

        $validated = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = CarbonImmutable::createFromFormat('!Y-m', $validated['month'] ?? now()->format('Y-m'))->startOfMonth();

        return view('admin.dashboard-settings.edit', ['dashboardSettingsInitialState' => [
            'csrf' => csrf_token(), 'settings' => $settings->get(), 'targets' => $settings->targetsFor($month),
            'updateUrl' => route('admin.dashboard-settings.update'), 'errors' => session('errors')?->all() ?? [],
        ]]);
    }

    public function update(UpdateDashboardSettingsRequest $request, DashboardSettingsService $settings, AuditService $audit): RedirectResponse
    {
        $settings->update((int) $request->validated('refresh_minutes'), (int) $request->validated('scroll_speed'));
        $month = CarbonImmutable::createFromFormat('!Y-m', $request->validated('target_month'))->startOfMonth();
        $settings->updateTargets(
            $month,
            (int) $request->validated('ralan_target'),
            (int) $request->validated('ranap_target'),
            (int) $request->validated('igd_target'),
        );
        $audit->record($request, 'admin.dashboard_settings_updated', 'administration', [
            'refresh_minutes' => (int) $request->validated('refresh_minutes'),
            'scroll_speed' => (int) $request->validated('scroll_speed'),
            'target_month' => $month->format('Y-m'),
            'ralan_target' => (int) $request->validated('ralan_target'),
            'ranap_target' => (int) $request->validated('ranap_target'),
            'igd_target' => (int) $request->validated('igd_target'),
        ]);

        return back()->with('status', 'Pengaturan dashboard berhasil diperbarui.');
    }

    public function updateTarget(UpdateDashboardTargetRequest $request, DashboardSettingsService $settings, AuditService $audit): JsonResponse
    {
        $month = CarbonImmutable::createFromFormat('!Y-m', $request->validated('target_month'))->startOfMonth();
        $settings->updateTargets(
            $month,
            (int) $request->validated('ralan_target'),
            (int) $request->validated('ranap_target'),
            (int) $request->validated('igd_target'),
        );
        $audit->record($request, 'admin.dashboard_targets_updated', 'administration', [
            'target_month' => $month->format('Y-m'),
            'ralan_target' => (int) $request->validated('ralan_target'),
            'ranap_target' => (int) $request->validated('ranap_target'),
            'igd_target' => (int) $request->validated('igd_target'),
        ]);

        return response()->json(['message' => 'Target pelayanan berhasil disimpan.', 'targets' => $settings->targetsFor($month)]);
    }
}
