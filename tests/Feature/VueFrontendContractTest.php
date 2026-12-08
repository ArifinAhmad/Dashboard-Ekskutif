<?php

namespace Tests\Feature;

use App\Models\ComplaintManagementReport;
use App\Models\InovasiPgts;
use App\Models\InovasiPojokHealing;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Simrs\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class VueFrontendContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_vue_shell_receives_server_filtered_navigation_and_user_context(): void
    {
        $user = $this->userWithPermissions(['dashboard.view', 'service.view']);
        $response = $this->actingAs($user)->get('/dashboard')->assertOk();
        $shell = $this->jsonScript($response->getContent(), 'data-frontend-shell');

        $this->assertSame($user->name, $shell['user']['name']);
        $this->assertTrue($shell['dashboard']['visible']);
        $this->assertEqualsCanonicalizing(['Pelayanan', 'Penunjang'], collect($shell['groups'])->pluck('label')->all());
        $this->assertEmpty($shell['administration']);
        $this->assertArrayHasKey('csrfToken', $shell);
    }

    public function test_dashboard_vue_payload_exposes_capabilities_without_financial_data_leak(): void
    {
        $user = $this->userWithPermissions(['dashboard.view']);
        $this->mock(DashboardService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('get')->once()->withArgs(fn ($from, $to, $financial, $identity) => $financial === false && $identity === false)->andReturn(['dailyRevenue' => collect()]);
            $mock->shouldReceive('statistics')->once()->andReturn(['period' => 'range', 'year' => 2026, 'month' => 12, 'series' => collect(), 'summary' => []]);
        });

        $response = $this->actingAs($user)->get('/dashboard')->assertOk();
        $payload = $this->jsonScript($response->getContent(), 'data-dashboard-initial-state');

        $this->assertFalse($payload['capabilities']['manageTargets']);
        $this->assertFalse($payload['capabilities']['viewServiceReports']);
        $this->assertSame([], $payload['revenue']);
        $this->assertSame([], $payload['endpoints']['serviceReports']);
        $this->assertArrayHasKey('statistics', $payload);
        $this->assertArrayHasKey('filter', $payload);
        $response->assertSee('data-dashboard-vue-root', false);
    }

    public function test_dashboard_vue_payload_exposes_service_report_routes_only_with_permission(): void
    {
        $user = $this->userWithPermissions(['dashboard.view', 'service.view']);
        $response = $this->actingAs($user)->get('/dashboard')->assertOk();
        $payload = $this->jsonScript($response->getContent(), 'data-dashboard-initial-state');

        $this->assertTrue($payload['capabilities']['viewServiceReports']);
        $this->assertSame(route('reports.show', ['pelayanan', 'rawat-jalan']), $payload['endpoints']['serviceReports']['ralan']);
        $this->assertSame(route('reports.show', ['pelayanan', 'rawat-inap']), $payload['endpoints']['serviceReports']['ranap']);
        $this->assertSame(route('reports.show', ['pelayanan', 'igd']), $payload['endpoints']['serviceReports']['igd']);
    }

    public function test_dashboard_vue_payload_includes_upp_and_innovation_charts_data(): void
    {
        $user = $this->userWithPermissions(['dashboard.view', 'quality-indicator.manage', 'innovation.manage']);
        ComplaintManagementReport::query()->create([
            'year' => 2026, 'quarter' => 1,
            'service_complaints' => 12, 'whistleblowing_system' => 1, 'gratification_control' => 0, 'conflict_of_interest' => 0,
            'destination_service' => 9, 'destination_support' => 3, 'destination_administration' => 1,
            'media_whatsapp' => 10, 'media_direct' => 3,
            'follow_up_required' => 13, 'follow_up_processing' => 2, 'follow_up_completed' => 11,
        ]);
        InovasiPojokHealing::query()->create([
            'tahun' => 2026, 'periode' => 'JAN - JUNI', 'jumlah_kegiatan' => 10, 'jumlah_sasaran' => 100,
            'jk_perempuan' => 60, 'jk_laki_laki' => 40,
            'usia_4_11' => 10, 'usia_12_16' => 15, 'usia_17_25' => 25, 'usia_26_35' => 20, 'usia_36_45' => 15, 'usia_46_55' => 10, 'usia_56_65' => 5,
        ]);
        InovasiPgts::query()->create(['tahun' => 2022, 'periode' => 'Tahunan', 'jumlah_sekolah' => null, 'total_siswa' => 558]);

        $this->mock(DashboardService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('get')->once()->andReturn(['dailyRevenue' => collect()]);
            $mock->shouldReceive('statistics')->once()->andReturn(['period' => 'range', 'year' => 2026, 'month' => 12, 'series' => collect(), 'summary' => []]);
        });

        $response = $this->actingAs($user)->get('/dashboard?display_mode=months_6')->assertOk();
        $payload = $this->jsonScript($response->getContent(), 'data-dashboard-initial-state');

        $this->assertSame('months_6', $payload['filter']['displayMode']);
        $this->assertSame(13, $payload['upp']['summary']['complaintTypes']);
        $this->assertSame(11, $payload['upp']['summary']['followUpCompleted']);
        $this->assertCount(1, $payload['upp']['quarters']);
        $this->assertCount(5, $payload['innovations']['modules']);
        $this->assertSame(100, $payload['innovations']['modules'][0]['primaryValue']);
        $this->assertSame(558, $payload['innovations']['modules'][1]['primaryValue']);
    }

    private function userWithPermissions(array $permissionNames): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'vue-test', 'label' => 'Vue Test']);
        $permissions = collect($permissionNames)->map(fn (string $name) => Permission::query()->firstOrCreate(['name' => $name], ['label' => $name]));
        $role->permissions()->attach($permissions);
        $user->roles()->attach($role);

        return $user;
    }

    private function jsonScript(string $html, string $attribute): array
    {
        preg_match('/<script type="application\/json" '.$attribute.'>(.*?)<\/script>/s', $html, $matches);

        return json_decode($matches[1] ?? '{}', true, flags: JSON_THROW_ON_ERROR);
    }
}
