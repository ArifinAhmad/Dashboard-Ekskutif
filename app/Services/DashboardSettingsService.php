<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\DashboardMonthlyTarget;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

class DashboardSettingsService
{
    private const CACHE_KEY = 'dashboard.settings.v1';

    public function get(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addDay(), function (): array {
            $settings = AppSetting::query()->whereIn('key', [
                'dashboard_refresh_seconds', 'dashboard_scroll_speed',
            ])->pluck('value', 'key');

            return [
                'refresh_seconds' => (int) ($settings['dashboard_refresh_seconds'] ?? config('simrs.dashboard_refresh_seconds', 600)),
                'scroll_speed' => (int) ($settings['dashboard_scroll_speed'] ?? 86),
            ];
        });
    }

    public function update(int $refreshMinutes, int $scrollSpeed): void
    {
        AppSetting::query()->upsert([
            ['key' => 'dashboard_refresh_seconds', 'value' => (string) ($refreshMinutes * 60), 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'dashboard_scroll_speed', 'value' => (string) $scrollSpeed, 'created_at' => now(), 'updated_at' => now()],
        ], ['key'], ['value', 'updated_at']);
        Cache::forget(self::CACHE_KEY);
    }

    public function targetsFor(CarbonInterface $month): array
    {
        $monthKey = $month->copy()->startOfMonth()->toDateString();
        $target = DashboardMonthlyTarget::query()->whereDate('month', $monthKey)->first();

        return [
            'month' => $month->format('Y-m'),
            'ralan_target' => $target?->ralan_target ?? 0,
            'ranap_target' => $target?->ranap_target ?? 0,
            'igd_target' => $target?->igd_target ?? 0,
        ];
    }

    public function updateTargets(CarbonInterface $month, int $ralanTarget, int $ranapTarget, int $igdTarget): void
    {
        DashboardMonthlyTarget::query()->updateOrCreate(
            ['month' => $month->copy()->startOfMonth()->toDateString()],
            ['ralan_target' => $ralanTarget, 'ranap_target' => $ranapTarget, 'igd_target' => $igdTarget],
        );
    }
}
