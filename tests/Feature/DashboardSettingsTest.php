<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
    }

    public function test_admin_can_update_dashboard_refresh_and_scroll_settings(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put('/administrasi/pengaturan-dashboard', [
            'refresh_minutes' => 15,
            'scroll_speed' => 120,
            'target_month' => '2026-11',
            'ralan_target' => 3000,
            'ranap_target' => 600,
            'igd_target' => 450,
        ])->assertRedirect()->assertSessionHas('status');

        $this->assertDatabaseHas('app_settings', ['key' => 'dashboard_refresh_seconds', 'value' => '900']);
        $this->assertDatabaseHas('app_settings', ['key' => 'dashboard_scroll_speed', 'value' => '120']);
        $this->assertDatabaseHas('dashboard_monthly_targets', ['month' => '2026-11-01', 'ralan_target' => 3000, 'ranap_target' => 600, 'igd_target' => 450]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.dashboard_settings_updated', 'user_id' => $admin->id]);
    }

    public function test_dashboard_settings_validate_safe_ranges(): void
    {
        $this->actingAs($this->admin())->put('/administrasi/pengaturan-dashboard', [
            'refresh_minutes' => 0,
            'scroll_speed' => 500,
            'target_month' => '11-2026',
            'ralan_target' => -1,
            'ranap_target' => 'abc',
            'igd_target' => 10000001,
        ])->assertSessionHasErrors(['refresh_minutes', 'scroll_speed', 'target_month', 'ralan_target', 'ranap_target', 'igd_target']);
    }

    public function test_regular_user_cannot_open_dashboard_settings(): void
    {
        $this->actingAs(User::factory()->create())->get('/administrasi/pengaturan-dashboard')->assertForbidden();
    }

    public function test_dashboard_settings_page_mounts_vue_payload(): void
    {
        $this->actingAs($this->admin())->get('/administrasi/pengaturan-dashboard?month=2026-11')
            ->assertOk()
            ->assertSee('data-admin-dashboard-settings-vue-root', false)
            ->assertSee('data-admin-dashboard-settings-initial-state', false)
            ->assertSee('"month":"2026-11"', false);
    }

    public function test_admin_can_update_target_from_dashboard_modal_idempotently(): void
    {
        $admin = $this->admin();
        $payload = ['target_month' => '2026-11', 'ralan_target' => 2500, 'ranap_target' => 500, 'igd_target' => 400];

        $this->actingAs($admin)->putJson('/administrasi/target-dashboard', $payload)->assertOk()->assertJsonPath('targets.ralan_target', 2500);
        $this->actingAs($admin)->putJson('/administrasi/target-dashboard', [...$payload, 'ralan_target' => 2750])->assertOk();

        $this->assertDatabaseCount('dashboard_monthly_targets', 1);
        $this->assertDatabaseHas('dashboard_monthly_targets', ['month' => '2026-11-01', 'ralan_target' => 2750]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.dashboard_targets_updated', 'user_id' => $admin->id]);
    }

    public function test_regular_user_cannot_update_dashboard_targets(): void
    {
        $this->actingAs(User::factory()->create())->putJson('/administrasi/target-dashboard', [
            'target_month' => '2026-11', 'ralan_target' => 1, 'ranap_target' => 1, 'igd_target' => 1,
        ])->assertForbidden();

        $this->assertDatabaseCount('dashboard_monthly_targets', 0);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->sole());

        return $user;
    }
}
