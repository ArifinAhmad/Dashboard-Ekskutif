<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;

class FrontendContext
{
    public function shell(Request $request, User $user, array $branding): array
    {
        $groups = collect(config('navigation'))->map(function (array $group, string $groupKey) use ($request, $user) {
            $items = collect($group['modules'])->flatMap(function (array $selection, string $moduleKey) use ($request, $user) {
                $module = config("reports.{$moduleKey}");
                if (! $module) {
                    return [];
                }

                $reports = collect($module['reports']);
                if (isset($selection['only'])) {
                    $reports = $reports->only($selection['only']);
                }
                if (isset($selection['except'])) {
                    $reports = $reports->except($selection['except']);
                }

                return $reports->filter(function (array $report) use ($module, $user): bool {
                    return $user->hasPermission($report['permission'] ?? $module['permission']);
                })->map(fn (array $report, string $reportKey) => [
                    'label' => $report['label'],
                    'module' => $moduleKey,
                    'moduleLabel' => $module['label'],
                    'href' => route('reports.show', [$moduleKey, $reportKey]),
                    'active' => $request->route('module') === $moduleKey && $request->route('report') === $reportKey,
                    'badge' => ($report['implemented'] ?? false) ? null : 'Roadmap',
                ])->values();
            })->values();

            if ($groupKey === 'penunjang' && ($user->hasPermission('pharmacy.view') || $user->hasPermission('support.view'))) {
                $items->prepend([
                    'label' => 'Dashboard Penunjang',
                    'module' => 'support',
                    'moduleLabel' => 'Penunjang',
                    'href' => route('support.dashboard'),
                    'active' => $request->routeIs('support.dashboard'),
                    'badge' => null,
                ]);
            }

            return [
                'key' => $groupKey,
                'label' => $group['label'],
                'active' => $items->contains('active', true),
                'items' => $items,
            ];
        })->filter(fn (array $group) => $group['items']->isNotEmpty())->values();

        $qualityItems = $user->hasPermission('quality-indicator.manage') ? collect([
            ['label' => 'Indikator Mutu Nasional', 'href' => route('quality-indicators.index'), 'route' => 'quality-indicators.index'],
            ['label' => 'Survei Kepuasan Masyarakat (IKM)', 'href' => route('quality-indicators.satisfaction-surveys.index'), 'route' => 'quality-indicators.satisfaction-surveys.*'],
            ['label' => 'Survei Persepsi Kualitas Pelayanan (SPKP)', 'href' => route('quality-indicators.spkp.index'), 'route' => 'quality-indicators.spkp.*'],
            ['label' => 'Survei Persepsi Anti Korupsi (SPAK)', 'href' => route('quality-indicators.spak.index'), 'route' => 'quality-indicators.spak.*'],
            ['label' => 'Unit Pengelolaan Pengaduan (UPP)', 'href' => route('quality-indicators.upp.index'), 'route' => 'quality-indicators.upp.*'],
        ])->map(fn (array $item) => [...$item, 'active' => $request->routeIs($item['route'])])->values() : collect();

        if ($qualityItems->isNotEmpty()) {
            $groups->push(['key' => 'input-mutu', 'label' => 'Input Mutu', 'active' => $qualityItems->contains('active', true), 'items' => $qualityItems]);
        }

        $canManageInnovations = $user->hasPermission('innovation.manage') || $user->hasPermission('quality-indicator.manage');
        $innovationItems = $canManageInnovations ? collect(app(InnovationCatalog::class)->all())
            ->map(fn (array $item, string $slug) => [
                'label' => $item['menuLabel'],
                'href' => route('innovations.index', $slug),
                'active' => $request->routeIs('innovations.*') && $request->route('type') === $slug,
            ])->values() : collect();

        if ($innovationItems->isNotEmpty()) {
            $groups->push(['key' => 'input-inovasi', 'label' => 'Input Data Inovasi', 'active' => $innovationItems->contains('active', true), 'items' => $innovationItems]);
        }

        $administration = $user->hasPermission('admin.manage') ? collect([
            ['label' => 'Pengguna & Role', 'href' => route('admin.access.index'), 'active' => $request->routeIs('admin.access.*', 'admin.users.*', 'admin.roles.*')],
            ...($user->isSuperAdmin() ? [['label' => 'Branding Aplikasi', 'href' => route('admin.branding.edit'), 'active' => $request->routeIs('admin.branding.*')]] : []),
            ['label' => 'Pengaturan Dashboard', 'href' => route('admin.dashboard-settings.edit'), 'active' => $request->routeIs('admin.dashboard-settings.*')],
            ['label' => 'Log Aktivitas & Error', 'href' => route('admin.activity-logs.index'), 'active' => $request->routeIs('admin.activity-logs.*')],
        ])->values() : collect();

        return [
            'brand' => [
                'application' => config('app.name'),
                'hospital' => $branding['hospitalProfile']['name'],
                'logoUrl' => $branding['applicationLogoUrl'],
            ],
            'user' => ['name' => $user->name, 'email' => $user->email, 'initials' => str($user->name)->substr(0, 2)->upper()->toString()],
            'dashboard' => ['label' => 'Dashboard', 'href' => route('dashboard'), 'active' => $request->routeIs('dashboard'), 'visible' => $user->hasPermission('dashboard.view')],
            'groups' => $groups,
            'administration' => $administration,
            'logoutUrl' => route('logout'),
            'pageTitle' => $request->routeIs('dashboard') ? 'Dashboard Eksekutif' : str($request->route()?->getName() ?? 'Dashboard')->replace(['.', '-'], ' ')->title()->toString(),
            'currentDate' => now()->translatedFormat('l, d F Y H:i').' WIB',
        ];
    }
}
