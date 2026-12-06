<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Simrs\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class DashboardDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_chart_endpoint_returns_selected_service_statistics_and_targets(): void
    {
        $user = $this->userWithPermissions(['dashboard.view', 'cashier.view', 'service.view']);

        $this->mock(DashboardService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('statistics')
                ->once()
                ->withArgs(fn ($asOf, $period, $year, $month) => $asOf->toDateString() === '2026-11-03'
                    && $period === 'weekly'
                    && $year === 2026
                    && $month === 11)
                ->andReturn([
                    'period' => 'weekly', 'year' => 2026, 'month' => 11, 'from' => '2026-10-28', 'to' => '2026-11-03',
                    'series' => collect([['bucket' => '2026-11-01', 'label' => 'Min, 01 Nov', 'ralan' => 8, 'ranap' => 2, 'igd' => 3]]),
                    'summary' => ['ralan_month' => 8, 'ranap_month' => 2, 'igd_month' => 3],
                ]);
        });

        $this->actingAs($user)
            ->getJson('/dashboard/data?period=weekly&year=2026&month=11&to=2026-11-03')
            ->assertOk()
            ->assertJsonPath('period', 'weekly')
            ->assertJsonPath('series.0.ralan', 8)
            ->assertJsonPath('targets.month', '2026-11');
    }

    public function test_chart_endpoint_validates_period_filters(): void
    {
        $user = $this->userWithPermissions(['dashboard.view']);

        $this->actingAs($user)
            ->getJson('/dashboard/data?period=quarterly&year=1999&month=13')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['period', 'year', 'month']);
    }

    public function test_chart_endpoint_preserves_custom_range_boundaries(): void
    {
        $user = $this->userWithPermissions(['dashboard.view']);

        $this->mock(DashboardService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('statistics')->once()->withArgs(fn ($asOf, $period, $year, $month, $from, $to) => $period === 'range'
                && $from->toDateString() === '2026-03-01'
                && $to->toDateString() === '2026-05-31')->andReturn(['series' => collect(), 'summary' => []]);
        });

        $this->actingAs($user)
            ->getJson('/dashboard/data?period=range&from=2026-03-01&to=2026-05-31')
            ->assertOk();
    }

    private function userWithPermissions(array $permissionNames): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'dashboard-test', 'label' => 'Dashboard Test']);
        $permissions = collect($permissionNames)->map(fn (string $name) => Permission::query()->create(['name' => $name, 'label' => $name]));
        $role->permissions()->attach($permissions);
        $user->roles()->attach($role);

        return $user;
    }
}
