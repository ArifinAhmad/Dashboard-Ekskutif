<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_sidebar_uses_five_governance_sections_and_preserves_report_routes(): void
    {
        $user = User::factory()->create();
        $permissions = collect(config('reports'))
            ->flatMap(fn (array $module) => collect($module['reports'] ?? [])
                ->pluck('permission')
                ->filter()
                ->push($module['permission']))
            ->push('dashboard.view', 'admin.manage')
            ->unique()
            ->map(fn (string $name) => Permission::query()->create(['name' => $name, 'label' => $name]));
        $role = Role::query()->create(['name' => 'direksi', 'label' => 'Direksi']);
        $role->permissions()->attach($permissions);
        $user->roles()->attach($role);

        $response = $this->actingAs($user)->get('/dashboard')->assertOk();

        $shell = $this->shellPayload($response->getContent());
        $this->assertTrue($shell['dashboard']['visible']);
        $this->assertSame(['Pelayanan', 'Penunjang', 'Tata Usaha', 'Mutu'], collect($shell['groups'])->pluck('label')->all());
        $this->assertSame(['Pengguna & Role', 'Pengaturan Dashboard', 'Log Aktivitas & Error'], collect($shell['administration'])->pluck('label')->all());

        foreach (config('reports') as $moduleKey => $module) {
            foreach ($module['reports'] as $reportKey => $report) {
                $this->assertTrue(collect($shell['groups'])->flatMap(fn ($group) => $group['items'])->contains('href', route('reports.show', [$moduleKey, $reportKey])));
            }
        }
    }

    public function test_sidebar_only_renders_groups_with_reports_the_user_can_access(): void
    {
        $user = User::factory()->create();
        $permission = Permission::query()->create(['name' => 'service.view', 'label' => 'Pelayanan']);
        $role = Role::query()->create(['name' => 'pelayanan', 'label' => 'Pelayanan']);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        $response = $this->actingAs($user)
            ->get('/laporan/pelayanan/rawat-jalan')
            ->assertOk();
        $shell = $this->shellPayload($response->getContent());
        $this->assertSame(['Pelayanan'], collect($shell['groups'])->pluck('label')->all());
        $items = collect($shell['groups'])->flatMap(fn ($group) => $group['items']);
        $this->assertTrue($items->contains('href', route('reports.show', ['pelayanan', 'rawat-jalan'])));
        $this->assertTrue($items->contains('href', route('reports.show', ['pelayanan', 'radiologi'])));
        $this->assertFalse($items->contains('href', route('reports.show', ['pelayanan', 'laboratorium'])));
        $this->assertFalse($items->contains('href', route('reports.show', ['farmasi', 'sisa-stok'])));
    }

    public function test_report_and_administration_pages_expose_visual_section_context(): void
    {
        $user = User::factory()->create();
        $permissions = collect(['service.view', 'admin.manage'])
            ->map(fn (string $name) => Permission::query()->create(['name' => $name, 'label' => $name]));
        $role = Role::query()->create(['name' => 'visual-context', 'label' => 'Visual Context']);
        $role->permissions()->attach($permissions);
        $user->roles()->attach($role);

        $this->actingAs($user)
            ->get('/laporan/pelayanan/rawat-jalan')
            ->assertOk()
            ->assertSee('data-page-section="service"', false);

        $this->actingAs($user)
            ->get('/administrasi/akses')
            ->assertOk()
            ->assertSee('data-page-section="administration"', false);
    }

    private function shellPayload(string $html): array
    {
        preg_match('/<script type="application\/json" data-frontend-shell>(.*?)<\/script>/s', $html, $matches);

        return json_decode($matches[1] ?? '{}', true, flags: JSON_THROW_ON_ERROR);
    }
}
