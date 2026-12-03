<?php

namespace Tests\Feature;

use App\Services\Simrs\DashboardService;
use Carbon\CarbonImmutable;
use Mockery\MockInterface;
use Tests\TestCase;

class RedisCacheCommandTest extends TestCase
{
    public function test_redis_health_command_is_registered(): void
    {
        $this->artisan('list')
            ->expectsOutputToContain('cache:check-redis')
            ->assertSuccessful();
    }

    public function test_dashboard_warmer_populates_general_financial_and_statistics_variants(): void
    {
        $this->mock(DashboardService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('get')->once()->withArgs(fn ($from, $to, $financial, $patientIdentity) => $from->toDateString() === '2026-11-24' && $to->toDateString() === '2026-11-24' && $financial === false && $patientIdentity === false)->andReturn([]);
            $mock->shouldReceive('get')->once()->withArgs(fn ($from, $to, $financial, $patientIdentity) => $financial === true && $patientIdentity === false)->andReturn([]);
            $mock->shouldReceive('statistics')->once()->withArgs(fn ($date, $period, $year, $month) => $date instanceof CarbonImmutable && $period === 'weekly' && $year === 2026 && $month === 11)->andReturn([]);
            $mock->shouldReceive('statistics')->once()->withArgs(fn ($date, $period, $year, $month) => $period === 'monthly' && $year === 2026 && $month === 11)->andReturn([]);
        });

        $this->artisan('simrs:warm-dashboard --date=2026-11-24')
            ->expectsOutputToContain('Cache dashboard umum, finansial, dan statistik 2026-11-24 siap.')
            ->assertSuccessful();
    }
}
