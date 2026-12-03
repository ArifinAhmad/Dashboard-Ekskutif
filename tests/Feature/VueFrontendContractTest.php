<?php

namespace Tests\Feature;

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
