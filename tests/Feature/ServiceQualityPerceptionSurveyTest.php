<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\ServiceQualityPerceptionSurvey;
use App\Models\User;
use App\Services\Simrs\DashboardService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class ServiceQualityPerceptionSurveyTest extends TestCase
{
    use RefreshDatabase;

    public function test_sub_admin_can_create_update_and_delete_spkp_with_derived_scale_and_audit(): void
    {
        $user = $this->qualityManager();

        $this->actingAs($user)->post('/indikator-mutu/spkp', [
            'year' => 2026, 'quarter' => 1, 'achievement_100' => 82.5, 'respondents' => 125,
            'achievement_4' => 99,
        ])->assertRedirect();

        $survey = ServiceQualityPerceptionSurvey::query()->firstOrFail();
        $this->assertSame(3.3, $survey->achievement_4);
        $this->assertSame($user->id, $survey->created_by);
        $this->assertDatabaseHas('audit_logs', ['event' => 'spkp.created', 'user_id' => $user->id]);

        $this->actingAs($user)->put("/indikator-mutu/spkp/{$survey->id}", [
            'year' => 2026, 'quarter' => 1, 'achievement_100' => 90, 'respondents' => 150,
        ])->assertRedirect();
        $this->assertSame(3.6, $survey->fresh()->achievement_4);
        $this->assertDatabaseHas('audit_logs', ['event' => 'spkp.updated', 'user_id' => $user->id]);

        $this->actingAs($user)->delete("/indikator-mutu/spkp/{$survey->id}")->assertRedirect();
        $this->assertDatabaseCount('service_quality_perception_surveys', 0);
        $this->assertDatabaseHas('audit_logs', ['event' => 'spkp.deleted', 'user_id' => $user->id]);
    }

    public function test_spkp_validates_unique_year_quarter_and_safe_ranges(): void
    {
        $user = $this->qualityManager();
        ServiceQualityPerceptionSurvey::query()->create(['year' => 2026, 'quarter' => 2, 'achievement_100' => 80, 'respondents' => 10]);

        $this->actingAs($user)->post('/indikator-mutu/spkp', [
            'year' => 2026, 'quarter' => 2, 'achievement_100' => 101, 'respondents' => -1,
        ])->assertSessionHasErrors(['quarter', 'achievement_100', 'respondents']);
    }

    public function test_user_without_manage_permission_cannot_modify_spkp(): void
    {
        $user = $this->userWithPermissions(['quality.view']);
        $this->actingAs($user)->get('/indikator-mutu/spkp')->assertForbidden();
        $this->actingAs($user)->post('/indikator-mutu/spkp', [])->assertForbidden();
    }

    public function test_spkp_form_has_requested_order_dropdown_readonly_scale_and_actions(): void
    {
        $user = $this->qualityManager();
        ServiceQualityPerceptionSurvey::query()->create(['year' => 2026, 'quarter' => 1, 'achievement_100' => 75, 'respondents' => 100]);

        $this->actingAs($user)->get('/indikator-mutu/spkp?year=2026')
            ->assertOk()
            ->assertSee('SURVEI PERSEPSI KUALITAS PELAYANAN (SPKP)', false)
            ->assertSeeInOrder(['1. Tahun', '2. Periode', '3. Capaian (100)', '4. Capaian (Skala 4)', '5. Jml. Responden', 'Simpan'])
            ->assertSee('Triwulan I')->assertSee('Triwulan II')->assertSee('Triwulan III')->assertSee('Triwulan IV')
            ->assertSee('data-scale-result', false)
            ->assertSee('readonly', false)
            ->assertSee('Edit')->assertSee('Hapus');
    }

    public function test_saved_spkp_is_listed_in_table_with_modal_edit_actions(): void
    {
        $survey = ServiceQualityPerceptionSurvey::query()->create(['year' => 2026, 'quarter' => 3, 'achievement_100' => 85, 'respondents' => 90]);
        $this->actingAs($this->qualityManager())->get('/indikator-mutu/spkp?year=2026')
            ->assertOk()->assertSee('quality-data-table', false)
            ->assertSeeInOrder(['Tahun', 'Periode', 'Capaian (100)', 'Skala 4', 'Responden', 'Aksi'])
            ->assertSee('data-modal-open="edit-spkp-'.$survey->id.'"', false);
        $this->actingAs($this->qualityManager())->get('/indikator-mutu/spkp?year=2026')
            ->assertSee('data-modal-open="create-spkp"', false)->assertSee('Tambah Data');
    }

    public function test_spkp_result_is_visible_on_main_dashboard(): void
    {
        CarbonImmutable::setTestNow('2026-11-28 08:00:00');
        $viewer = $this->userWithPermissions(['dashboard.view']);
        ServiceQualityPerceptionSurvey::query()->create(['year' => 2026, 'quarter' => 2, 'achievement_100' => 86.25, 'respondents' => 175]);
        $this->mock(DashboardService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('get')->once()->andThrow(new \RuntimeException('SIMRS unavailable'));
            $mock->shouldReceive('statistics')->once()->andThrow(new \RuntimeException('SIMRS unavailable'));
        });

        $this->actingAs($viewer)->get('/dashboard')
            ->assertOk()
            ->assertSee('Ringkasan SPKP 2026')
            ->assertSee('Triwulan 2')
            ->assertSee('86,25')
            ->assertSee('3,45')
            ->assertSee('175 responden')
            ->assertDontSee('Kelola SPKP');
    }

    private function qualityManager(): User
    {
        return $this->userWithPermissions(['quality-indicator.manage']);
    }

    private function userWithPermissions(array $permissionNames): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'spkp-test-'.str()->random(6), 'label' => 'SPKP Test']);
        $permissions = collect($permissionNames)->map(fn (string $name) => Permission::query()->firstOrCreate(['name' => $name], ['label' => $name]));
        $role->permissions()->attach($permissions);
        $user->roles()->attach($role);

        return $user;
    }
}
