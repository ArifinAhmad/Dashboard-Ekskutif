<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Simrs\DashboardService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DashboardDisplayModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_defaults_to_today_mode(): void
    {
        CarbonImmutable::setTestNow('2026-11-24 08:00:00');
        $user = $this->dashboardUser();
        $this->mockDashboard('2026-11-24', '2026-11-24');

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertSee('"displayMode":"today"', false)
            ->assertSee('"from":"2026-11-24"', false);
    }

    public function test_dashboard_accepts_an_inclusive_date_range(): void
    {
        $user = $this->dashboardUser();
        $this->mockDashboard('2026-11-01', '2026-11-15');

        $this->actingAs($user)->get('/dashboard?display_mode=range&from=2026-11-01&to=2026-11-15')
            ->assertOk()
            ->assertSee('"displayMode":"range"', false)
            ->assertSee('"from":"2026-11-01"', false)
            ->assertSee('"to":"2026-11-15"', false);
    }

    public function test_dashboard_expands_selected_month_to_the_full_month(): void
    {
        $user = $this->dashboardUser();
        $this->mockDashboard('2026-02-01', '2026-02-28');

        $this->actingAs($user)->get('/dashboard?display_mode=month&selected_month=2026-02')
            ->assertOk()
            ->assertSee('"displayMode":"month"', false)
            ->assertSee('"selectedMonth":"2026-02"', false)
            ->assertSee('"from":"2026-02-01"', false)
            ->assertSee('"to":"2026-02-28"', false);
    }

    #[DataProvider('monthRangeModes')]
    public function test_dashboard_supports_calendar_month_ranges(string $mode, string $from, string $label): void
    {
        CarbonImmutable::setTestNow('2026-11-28 08:00:00');
        $user = $this->dashboardUser();
        $this->mockDashboard($from, '2026-11-28');

        $this->actingAs($user)->get('/dashboard?display_mode='.$mode)
            ->assertOk()
            ->assertSee('"displayMode":"'.$mode.'"', false)
            ->assertSee('"from":"'.$from.'"', false)
            ->assertSee('"to":"2026-11-28"', false);
    }

    public static function monthRangeModes(): array
    {
        return [
            'three months' => ['months_3', '2026-09-01', '3 Bulan Terakhir'],
            'six months' => ['months_6', '2026-06-01', '6 Bulan Terakhir'],
            'nine months' => ['months_9', '2026-03-01', '9 Bulan Terakhir'],
        ];
    }

    public function test_dashboard_rejects_invalid_display_filter(): void
    {
        $this->actingAs($this->dashboardUser())
            ->get('/dashboard?display_mode=quarter&selected_month=02-2026')
            ->assertSessionHasErrors(['display_mode', 'selected_month']);
    }

    private function mockDashboard(string $from, string $to): void
    {
        $this->mock(DashboardService::class, function (MockInterface $mock) use ($from, $to): void {
            $mock->shouldReceive('get')->once()->withArgs(fn ($start, $end) => $start->toDateString() === $from && $end->toDateString() === $to)->andReturn([
                'registration' => (object) ['total' => 0], 'inpatient' => (object) ['aktif' => 0], 'payers' => collect(),
            ]);
            $mock->shouldReceive('statistics')->once()->withArgs(fn ($asOf, $period, $year, $month, $start, $end) => $period === 'range' && $start->toDateString() === $from && $end->toDateString() === $to)->andReturn([
                'period' => 'range', 'year' => (int) substr($to, 0, 4), 'month' => (int) substr($to, 5, 2),
                'from' => $from, 'to' => $to, 'series' => collect(),
                'summary' => ['ralan_selected' => 12, 'ranap_selected' => 3, 'igd_selected' => 2],
            ]);
        });
    }

    private function dashboardUser(): User
    {
        $user = User::factory()->create();
        $permission = Permission::query()->create(['name' => 'dashboard.view', 'label' => 'Dashboard']);
        $role = Role::query()->create(['name' => 'dashboard-display', 'label' => 'Dashboard Display']);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        return $user;
    }
}
