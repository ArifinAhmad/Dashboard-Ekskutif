<?php

namespace Tests\Feature;

use App\Models\CommunitySatisfactionSurvey;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Simrs\DashboardService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class CommunitySatisfactionSurveyTest extends TestCase
{
    use RefreshDatabase;

    public function test_sub_admin_can_create_update_and_delete_survey_with_derived_scale_and_audit(): void
    {
        $user = $this->qualityManager();

        $this->actingAs($user)->post('/indikator-mutu/survei-kepuasan', [
            'year' => 2026, 'quarter' => 1, 'achievement_100' => 87.5, 'respondents' => 240,
            'achievement_4' => 99,
        ])->assertRedirect();

        $survey = CommunitySatisfactionSurvey::query()->firstOrFail();
        $this->assertSame(3.5, $survey->achievement_4);
        $this->assertSame(240, $survey->respondents);
        $this->assertSame($user->id, $survey->created_by);
        $this->assertDatabaseHas('audit_logs', ['event' => 'community_satisfaction.created', 'user_id' => $user->id]);

        $this->actingAs($user)->put("/indikator-mutu/survei-kepuasan/{$survey->id}", [
            'year' => 2026, 'quarter' => 1, 'achievement_100' => 90, 'respondents' => 300,
        ])->assertRedirect();
        $this->assertSame(3.6, $survey->fresh()->achievement_4);
        $this->assertDatabaseHas('audit_logs', ['event' => 'community_satisfaction.updated', 'user_id' => $user->id]);

        $this->actingAs($user)->delete("/indikator-mutu/survei-kepuasan/{$survey->id}")->assertRedirect();
        $this->assertDatabaseCount('community_satisfaction_surveys', 0);
        $this->assertDatabaseHas('audit_logs', ['event' => 'community_satisfaction.deleted', 'user_id' => $user->id]);
    }

    public function test_survey_validates_unique_year_quarter_and_safe_ranges(): void
    {
        $user = $this->qualityManager();
        CommunitySatisfactionSurvey::query()->create(['year' => 2026, 'quarter' => 2, 'achievement_100' => 80, 'respondents' => 10]);

        $this->actingAs($user)->post('/indikator-mutu/survei-kepuasan', [
            'year' => 2026, 'quarter' => 2, 'achievement_100' => 101, 'respondents' => -1,
        ])->assertSessionHasErrors(['quarter', 'achievement_100', 'respondents']);

        $this->assertDatabaseCount('community_satisfaction_surveys', 1);
    }

    public function test_user_without_manage_permission_cannot_modify_survey(): void
    {
        $user = $this->userWithPermissions(['dashboard.view', 'quality.view']);

        $this->actingAs($user)->post('/indikator-mutu/survei-kepuasan', [])->assertForbidden();
    }

    public function test_second_form_follows_requested_order_and_uses_readonly_scale(): void
    {
        $this->actingAs($this->qualityManager())
            ->get('/indikator-mutu/survei-kepuasan?year=2026')
            ->assertOk()
            ->assertSee('Survei Kepuasan Masyarakat (IKM)')
            ->assertSeeInOrder(['1. Tahun', '2. Periode', '3. Capaian (100)', '4. Capaian (Skala 4)', '5. Jumlah Responden', 'Simpan Survei'])
            ->assertSee('Triwulan I')
            ->assertSee('Triwulan IV')
            ->assertSee('data-ikm-scale', false)
            ->assertSee('readonly', false);
    }

    public function test_saved_ikm_is_listed_in_table_with_modal_edit_actions(): void
    {
        $survey = CommunitySatisfactionSurvey::query()->create(['year' => 2026, 'quarter' => 2, 'achievement_100' => 88, 'respondents' => 120]);
        $this->actingAs($this->qualityManager())->get('/indikator-mutu/survei-kepuasan?year=2026')
            ->assertOk()->assertSee('quality-data-table', false)
            ->assertSeeInOrder(['Tahun', 'Periode', 'Capaian (100)', 'Skala 4', 'Responden', 'Aksi'])
            ->assertSee('data-modal-open="edit-ikm-'.$survey->id.'"', false)
            ->assertSee('Edit')->assertSee('Hapus');
        $this->actingAs($this->qualityManager())->get('/indikator-mutu/survei-kepuasan?year=2026')
            ->assertSee('data-modal-open="create-ikm"', false)->assertSee('Tambah Data');
    }

    public function test_survey_is_visible_on_dashboard_for_selected_year(): void
    {
        CarbonImmutable::setTestNow('2026-11-28 08:00:00');
        $viewer = $this->userWithPermissions(['dashboard.view']);
        CommunitySatisfactionSurvey::query()->create(['year' => 2026, 'quarter' => 3, 'achievement_100' => 92.5, 'respondents' => 350]);
        $this->mock(DashboardService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('get')->once()->andThrow(new \RuntimeException('SIMRS unavailable'));
            $mock->shouldReceive('statistics')->once()->andThrow(new \RuntimeException('SIMRS unavailable'));
        });

        $this->actingAs($viewer)->get('/dashboard')
            ->assertOk()
            ->assertSee('Ringkasan IKM 2026')
            ->assertSee('Triwulan 3')
            ->assertSee('92,50')
            ->assertSee('3,70')
            ->assertSee('350 responden')
            ->assertDontSee('Kelola IKM');
    }

    public function test_ikm_save_message_uses_global_success_popup(): void
    {
        $user = $this->qualityManager();
        $this->actingAs($user)->post('/indikator-mutu/survei-kepuasan', [
            'year' => 2026, 'quarter' => 4, 'achievement_100' => 90, 'respondents' => 200,
        ])->assertRedirect();
        $this->actingAs($user)->get('/indikator-mutu/survei-kepuasan?year=2026')
            ->assertSee('data-success-toast', false)
            ->assertSee('Survei Kepuasan Masyarakat berhasil disimpan.');
    }

    private function qualityManager(): User
    {
        return $this->userWithPermissions(['dashboard.view', 'quality.view', 'quality-indicator.manage']);
    }

    private function userWithPermissions(array $permissionNames): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'ikm-test-'.str()->random(6), 'label' => 'IKM Test']);
        $permissions = collect($permissionNames)->map(fn (string $name) => Permission::query()->firstOrCreate(['name' => $name], ['label' => $name]));
        $role->permissions()->attach($permissions);
        $user->roles()->attach($role);

        return $user;
    }
}
