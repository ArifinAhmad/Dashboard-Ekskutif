<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Simrs\ReportManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class SupportDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_support_dashboard_mounts_vue_and_excludes_removed_modules(): void
    {
        $user = User::factory()->create();
        $permission = Permission::query()->create(['name' => 'pharmacy.view', 'label' => 'Farmasi']);
        $role = Role::query()->create(['name' => 'farmasi', 'label' => 'Farmasi']);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);
        $expectedCalls = count(config('reports.farmasi.reports'));
        $this->mock(ReportManager::class, fn (MockInterface $mock) => $mock->shouldReceive('get')->times($expectedCalls)->andReturn([
            'summary' => ['Jumlah' => 1],
            'sections' => [[
                'title' => 'Top Data',
                'columns' => ['label' => 'Kategori', 'total' => 'Jumlah'],
                'formats' => ['total' => 'number'],
                'rows' => collect([(object) ['label' => 'Data A', 'total' => 10]]),
            ]],
        ]));
        $this->actingAs($user)->get('/penunjang')->assertOk()
            ->assertSee('data-support-overview-vue-root', false)
            ->assertSee('data-support-overview-initial-state', false)
            ->assertSee('"chartTitle":"Top Data"', false)
            ->assertSee('"chartFormat":"number"', false)
            ->assertSee('"topRows":[', false)
            ->assertSee('"topMedicines":[', false)
            ->assertDontSee('"report":"radiologi"', false)
            ->assertDontSee('Inventori Nonmedis')->assertDontSee('Inventori Dapur');
    }
}
