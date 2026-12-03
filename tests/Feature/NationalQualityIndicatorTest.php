<?php

namespace Tests\Feature;

use App\Models\NationalQualityIndicator;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Simrs\DashboardService;
use Carbon\CarbonImmutable;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class NationalQualityIndicatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_sub_admin_quality_role_with_least_privilege(): void
    {
        $this->seed(RbacSeeder::class);
        $this->seed(RbacSeeder::class);

        $role = Role::query()->where('name', 'sub-admin-mutu')->with('permissions')->firstOrFail();

        $this->assertSame('Sub Admin Mutu', $role->label);
        $this->assertEqualsCanonicalizing(
            ['dashboard.view', 'quality.view', 'quality-indicator.manage'],
            $role->permissions->pluck('name')->all(),
        );
        $this->assertFalse($role->permissions->contains('name', 'admin.manage'));
        $this->assertDatabaseCount('roles', 8);
    }

    public function test_sub_admin_quality_can_create_update_and_delete_indicator_with_audit(): void
    {
        $user = $this->qualityManager();

        $this->actingAs($user)->post('/indikator-mutu', [
            'period' => '2026-11', 'code' => ' inm-01 ', 'name' => 'Kepatuhan Kebersihan Tangan',
            'numerator' => 95, 'denominator' => 100, 'target' => 90, 'target_direction' => 'minimum', 'notes' => 'Data sintetis',
        ])->assertRedirect();

        $indicator = NationalQualityIndicator::query()->firstOrFail();
        $this->assertSame('INM-01', $indicator->code);
        $this->assertSame('2026-11-01', $indicator->period->toDateString());
        $this->assertSame(95.0, $indicator->achievement);
        $this->assertTrue($indicator->target_met);
        $this->assertSame($user->id, $indicator->created_by);
        $this->assertDatabaseHas('audit_logs', ['event' => 'quality_indicator.created', 'user_id' => $user->id]);

        $this->actingAs($user)->put("/indikator-mutu/{$indicator->id}", [
            'period' => '2026-11', 'code' => 'INM-01', 'name' => 'Kepatuhan Kebersihan Tangan',
            'numerator' => 80, 'denominator' => 100, 'target' => 90, 'target_direction' => 'minimum',
        ])->assertRedirect();
        $this->assertFalse($indicator->fresh()->target_met);
        $this->assertDatabaseHas('audit_logs', ['event' => 'quality_indicator.updated', 'user_id' => $user->id]);

        $this->actingAs($user)->delete("/indikator-mutu/{$indicator->id}")->assertRedirect();
        $this->assertDatabaseMissing('national_quality_indicators', ['id' => $indicator->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'quality_indicator.deleted', 'user_id' => $user->id]);
    }

    public function test_indicator_validation_prevents_duplicate_month_code_and_invalid_denominator(): void
    {
        $user = $this->qualityManager();
        NationalQualityIndicator::query()->create([
            'period' => '2026-11-01', 'code' => 'INM-01', 'name' => 'Indikator A', 'numerator' => 1,
            'denominator' => 1, 'target' => 100, 'target_direction' => 'minimum',
        ]);

        $this->actingAs($user)->post('/indikator-mutu', [
            'period' => '2026-11', 'code' => 'INM-01', 'name' => 'Duplikat', 'numerator' => 1,
            'denominator' => 0, 'target' => 101, 'target_direction' => 'other',
        ])->assertSessionHasErrors(['code', 'denominator', 'target', 'target_direction']);

        $this->assertDatabaseCount('national_quality_indicators', 1);
    }

    public function test_quality_view_without_manage_permission_cannot_access_crud(): void
    {
        $user = $this->userWithPermissions(['dashboard.view', 'quality.view']);

        $this->actingAs($user)->get('/indikator-mutu')->assertForbidden();
        $this->actingAs($user)->post('/indikator-mutu', [])->assertForbidden();
    }

    public function test_quality_input_form_is_vertical_and_follows_column_order(): void
    {
        $this->actingAs($this->qualityManager())
            ->get('/indikator-mutu?period=2026-11')
            ->assertOk()
            ->assertSee('imn-form-vertical', false)
            ->assertSee('data-modal-open="create-imn"', false)
            ->assertSee('id="create-imn"', false)
            ->assertSee('Tambah Data')
            ->assertSeeInOrder([
                '1. Periode', '2. Kode Indikator', '3. Nama Indikator', '4. Numerator',
                '5. Denominator', '6. Target (%)', '7. Arah Target', '8. Catatan', 'Simpan Indikator',
            ]);
    }

    public function test_saved_indicators_are_listed_in_table_with_modal_edit_actions(): void
    {
        $indicator = NationalQualityIndicator::query()->create([
            'period' => '2026-11-01', 'code' => 'INM-09', 'name' => 'Kepatuhan Penggunaan APD',
            'numerator' => 90, 'denominator' => 100, 'target' => 95, 'target_direction' => 'minimum',
        ]);

        $this->actingAs($this->qualityManager())->get('/indikator-mutu?period=2026-11')
            ->assertOk()
            ->assertSee('quality-data-table', false)
            ->assertSeeInOrder(['Periode', 'Kode', 'Nama Indikator', 'Numerator', 'Denominator', 'Capaian', 'Target', 'Status', 'Aksi'])
            ->assertSee('Kepatuhan Penggunaan APD')
            ->assertSee('data-modal-open="edit-imn-'.$indicator->id.'"', false)
            ->assertSee('Edit')->assertSee('Hapus');
    }

    public function test_invalid_create_reopens_input_popup(): void
    {
        $this->actingAs($this->qualityManager())->from('/indikator-mutu')->post('/indikator-mutu', [])->assertRedirect('/indikator-mutu');
        $this->actingAs($this->qualityManager())->get('/indikator-mutu')
            ->assertSee('id="create-imn"', false)
            ->assertSee('data-modal-auto-open', false);
    }

    public function test_successful_save_shows_global_success_popup(): void
    {
        $user = $this->qualityManager();
        $this->actingAs($user)->post('/indikator-mutu', [
            'period' => '2026-11', 'code' => 'INM-10', 'name' => 'Kepatuhan Verifikasi',
            'numerator' => 10, 'denominator' => 10, 'target' => 100, 'target_direction' => 'minimum',
        ])->assertRedirect();

        $this->actingAs($user)->get('/indikator-mutu?period=2026-11')
            ->assertOk()
            ->assertSee('data-success-toast', false)
            ->assertSee('success-toast-icon', false)
            ->assertSee('Berhasil')
            ->assertSee('Indikator Mutu Nasional berhasil ditambahkan.')
            ->assertSee('data-success-toast-close', false)
            ->assertDontSee('<div class="alert success">', false);
    }

    public function test_quality_input_sidebar_has_five_separate_submenus(): void
    {
        $response = $this->actingAs($this->qualityManager())->get('/indikator-mutu')->assertOk();

        $response->assertSeeInOrder([
            'Indikator Mutu Nasional',
            'Survei Kepuasan Masyarakat (IKM)',
            'Survei Persepsi Kualitas Pelayanan (SPKP)',
            'Survei Persepsi Anti Korupsi (SPAK)',
            'Unit Pengelolaan Pengaduan (UPP)',
        ])->assertDontSee('Survei Kepuasan Masyarakat (IKM)</h2>', false);

        $this->actingAs($this->qualityManager())->get('/indikator-mutu/spkp')->assertOk()->assertSee('Survei Persepsi Kualitas Pelayanan (SPKP)');
        $this->actingAs($this->qualityManager())->get('/indikator-mutu/spak')->assertOk()->assertSee('Survei Persepsi Anti Korupsi (SPAK)');
        $this->actingAs($this->qualityManager())->get('/indikator-mutu/upp')->assertOk()->assertSee('Unit Pengelolaan Pengaduan (UPP)');
    }

    public function test_indicator_supports_maximum_target_direction(): void
    {
        $indicator = NationalQualityIndicator::query()->create([
            'period' => '2026-11-01', 'code' => 'INM-02', 'name' => 'Waktu Tunggu',
            'numerator' => 5, 'denominator' => 100, 'target' => 10, 'target_direction' => 'maximum',
        ]);

        $this->assertSame(5.0, $indicator->achievement);
        $this->assertTrue($indicator->target_met);
    }

    public function test_indicator_is_visible_on_dashboard_even_when_simrs_is_unavailable(): void
    {
        CarbonImmutable::setTestNow('2026-11-28 08:00:00');
        $viewer = $this->userWithPermissions(['dashboard.view']);
        NationalQualityIndicator::query()->create([
            'period' => '2026-11-01', 'code' => 'INM-03', 'name' => 'Kepatuhan Identifikasi Pasien',
            'numerator' => 98, 'denominator' => 100, 'target' => 100, 'target_direction' => 'minimum',
        ]);
        $this->mock(DashboardService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('get')->once()->andThrow(new \RuntimeException('SIMRS unavailable'));
            $mock->shouldReceive('statistics')->once()->andThrow(new \RuntimeException('SIMRS unavailable'));
        });

        $this->actingAs($viewer)->get('/dashboard')
            ->assertOk()
            ->assertSee('Kepatuhan Identifikasi Pasien')
            ->assertSee('98,00%')
            ->assertSee('"connected":false', false)
            ->assertDontSee('Kelola IMN');
    }

    private function qualityManager(): User
    {
        return $this->userWithPermissions(['dashboard.view', 'quality.view', 'quality-indicator.manage']);
    }

    private function userWithPermissions(array $permissionNames): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'quality-test-'.str()->random(6), 'label' => 'Quality Test']);
        $permissions = collect($permissionNames)->map(fn (string $name) => Permission::query()->firstOrCreate(['name' => $name], ['label' => $name]));
        $role->permissions()->attach($permissions);
        $user->roles()->attach($role);

        return $user;
    }
}
