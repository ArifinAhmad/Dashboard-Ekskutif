<?php

namespace Tests\Feature;

use App\Models\AntiCorruptionPerceptionSurvey;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Simrs\DashboardService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class AntiCorruptionPerceptionSurveyTest extends TestCase
{
    use RefreshDatabase;

    public function test_sub_admin_can_create_update_and_delete_spak_with_derived_scale_and_audit(): void
    {
        $user = $this->qualityManager();
        $this->actingAs($user)->post('/indikator-mutu/spak', [
            'year' => 2026, 'quarter' => 1, 'achievement_100' => 95, 'respondents' => 200, 'achievement_4' => 99,
        ])->assertRedirect();

        $survey = AntiCorruptionPerceptionSurvey::query()->firstOrFail();
        $this->assertSame(3.8, $survey->achievement_4);
        $this->assertSame($user->id, $survey->created_by);
        $this->assertDatabaseHas('audit_logs', ['event' => 'spak.created', 'user_id' => $user->id]);

        $this->actingAs($user)->put("/indikator-mutu/spak/{$survey->id}", [
            'year' => 2026, 'quarter' => 1, 'achievement_100' => 90, 'respondents' => 250,
        ])->assertRedirect();
        $this->assertSame(3.6, $survey->fresh()->achievement_4);
        $this->assertDatabaseHas('audit_logs', ['event' => 'spak.updated', 'user_id' => $user->id]);

        $this->actingAs($user)->delete("/indikator-mutu/spak/{$survey->id}")->assertRedirect();
        $this->assertDatabaseCount('anti_corruption_perception_surveys', 0);
        $this->assertDatabaseHas('audit_logs', ['event' => 'spak.deleted', 'user_id' => $user->id]);
    }

    public function test_spak_validates_unique_year_quarter_and_safe_ranges(): void
    {
        $user = $this->qualityManager();
        AntiCorruptionPerceptionSurvey::query()->create(['year' => 2026, 'quarter' => 2, 'achievement_100' => 80, 'respondents' => 10]);
        $this->actingAs($user)->post('/indikator-mutu/spak', [
            'year' => 2026, 'quarter' => 2, 'achievement_100' => 101, 'respondents' => -1,
        ])->assertSessionHasErrors(['quarter', 'achievement_100', 'respondents']);
    }

    public function test_user_without_manage_permission_cannot_modify_spak(): void
    {
        $user = $this->userWithPermissions(['quality.view']);
        $this->actingAs($user)->get('/indikator-mutu/spak')->assertForbidden();
        $this->actingAs($user)->post('/indikator-mutu/spak', [])->assertForbidden();
    }

    public function test_spak_form_has_requested_order_dropdown_readonly_scale_and_actions(): void
    {
        $user = $this->qualityManager();
        AntiCorruptionPerceptionSurvey::query()->create(['year' => 2026, 'quarter' => 1, 'achievement_100' => 75, 'respondents' => 100]);
        $this->actingAs($user)->get('/indikator-mutu/spak?year=2026')
            ->assertOk()
            ->assertSee('SURVEI PERSEPSI ANTI KORUPSI (SPAK)', false)
            ->assertSeeInOrder(['1. Tahun', '2. Periode', '3. Capaian (100)', '4. Capaian (Skala 4)', '5. Jml. Responden', 'Simpan'])
            ->assertSee('Triwulan I')->assertSee('Triwulan IV')
            ->assertSee('data-scale-result', false)->assertSee('readonly', false)
            ->assertSee('Edit')->assertSee('Hapus');
    }

    public function test_saved_spak_is_listed_in_table_with_modal_edit_actions(): void
    {
        $survey = AntiCorruptionPerceptionSurvey::query()->create(['year' => 2026, 'quarter' => 4, 'achievement_100' => 91, 'respondents' => 110]);
        $this->actingAs($this->qualityManager())->get('/indikator-mutu/spak?year=2026')
            ->assertOk()->assertSee('quality-data-table', false)
            ->assertSeeInOrder(['Tahun', 'Periode', 'Capaian (100)', 'Skala 4', 'Responden', 'Aksi'])
            ->assertSee('data-modal-open="edit-spak-'.$survey->id.'"', false);
        $this->actingAs($this->qualityManager())->get('/indikator-mutu/spak?year=2026')
            ->assertSee('data-modal-open="create-spak"', false)->assertSee('Tambah Data');
    }

    public function test_spak_result_is_visible_on_main_dashboard(): void
    {
        CarbonImmutable::setTestNow('2026-11-28 08:00:00');
        $viewer = $this->userWithPermissions(['dashboard.view']);
        AntiCorruptionPerceptionSurvey::query()->create(['year' => 2026, 'quarter' => 4, 'achievement_100' => 93.75, 'respondents' => 220]);
        $this->mock(DashboardService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('get')->once()->andThrow(new \RuntimeException('SIMRS unavailable'));
            $mock->shouldReceive('statistics')->once()->andThrow(new \RuntimeException('SIMRS unavailable'));
        });

        $this->actingAs($viewer)->get('/dashboard')
            ->assertOk()
            ->assertSee('Ringkasan SPAK 2026')
            ->assertSee('Triwulan 4')
            ->assertSee('93,75')
            ->assertSee('3,75')
            ->assertSee('220 responden')
            ->assertDontSee('Kelola SPAK');
    }

    private function qualityManager(): User
    {
        return $this->userWithPermissions(['quality-indicator.manage']);
    }

    private function userWithPermissions(array $permissionNames): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'spak-test-'.str()->random(6), 'label' => 'SPAK Test']);
        $permissions = collect($permissionNames)->map(fn (string $name) => Permission::query()->firstOrCreate(['name' => $name], ['label' => $name]));
        $role->permissions()->attach($permissions);
        $user->roles()->attach($role);

        return $user;
    }
}
