<?php

namespace Tests\Feature;

use App\Models\InovasiLaporBudir;
use App\Models\InovasiMutiaraSukma;
use App\Models\InovasiPgts;
use App\Models\InovasiPojokHealing;
use App\Models\InovasiSiDoireg;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InnovationDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_sidebar_places_input_data_inovasi_immediately_after_input_mutu_with_five_prd_submenus(): void
    {
        $user = $this->userWithPermissions(['dashboard.view', 'quality-indicator.manage', 'innovation.manage']);
        $response = $this->actingAs($user)->get('/input-inovasi/pojok-healing')->assertOk();

        preg_match('/<script type="application\/json" data-frontend-shell>(.*?)<\/script>/s', $response->getContent(), $matches);
        $shell = json_decode($matches[1] ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $groupLabels = collect($shell['groups'])->pluck('label')->values()->all();

        $mutuIndex = array_search('Input Mutu', $groupLabels, true);
        $inovasiIndex = array_search('Input Data Inovasi', $groupLabels, true);

        $this->assertNotFalse($mutuIndex);
        $this->assertSame($mutuIndex + 1, $inovasiIndex);

        $inovasiGroup = collect($shell['groups'])->firstWhere('key', 'input-inovasi');
        $this->assertSame([
            'Inovasi Pojok Healing',
            'Psikolog Goes To School (PGTS)',
            'Aplikasi Mutiara Sukma',
            'Fitur Lapor Budir Mutiara Sukma',
            'SI DOIREG',
        ], collect($inovasiGroup['items'])->pluck('label')->all());
    }

    public function test_unauthorized_user_cannot_access_innovation_endpoints(): void
    {
        $user = $this->userWithPermissions(['dashboard.view']);

        $this->actingAs($user)->get('/input-inovasi/pojok-healing')->assertForbidden();
        $this->actingAs($user)->post('/input-inovasi/pgts', ['tahun' => 2026, 'total_siswa' => 100])->assertForbidden();
        $this->actingAs($user)->get('/input-inovasi/si-doireg/ekspor-csv')->assertForbidden();
    }

    public function test_pojok_healing_enforces_gender_and_age_totals_equal_sasaran_and_prevents_duplicates(): void
    {
        $user = $this->userWithPermissions(['innovation.manage']);

        // Invalid gender total (400 + 294 != 711)
        $this->actingAs($user)->post('/input-inovasi/pojok-healing', $this->validPojokHealingPayload([
            'jk_perempuan' => 400,
        ]))->assertSessionHasErrors('jk_perempuan');

        // Invalid age total (20 instead of 23 -> sum 708 != 711)
        $this->actingAs($user)->post('/input-inovasi/pojok-healing', $this->validPojokHealingPayload([
            'usia_4_11' => 20,
        ]))->assertSessionHasErrors('usia_4_11');

        $this->assertDatabaseCount('inovasi_pojok_healing', 0);

        // Valid payload (including screening sum > jumlah_sasaran as allowed by PRD)
        $this->actingAs($user)->post('/input-inovasi/pojok-healing', $this->validPojokHealingPayload([
            'periode' => '',
            'skrining_depresi' => 300,
            'skrining_cemas' => 350,
            'skrining_somatik' => 250,
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $record = InovasiPojokHealing::query()->firstOrFail();
        $this->assertSame(2022, $record->tahun);
        $this->assertSame('Tahunan', $record->periode);
        $this->assertSame(711, $record->jumlah_sasaran);

        // Duplicate (tahun + periode, case-insensitive) must be rejected
        $this->actingAs($user)->post('/input-inovasi/pojok-healing', $this->validPojokHealingPayload([
            'periode' => 'tahunan',
        ]))->assertSessionHasErrors('periode');

        // Update existing record periode (e.g. partial -> full year) succeeds
        $this->actingAs($user)->put("/input-inovasi/pojok-healing/{$record->id}", $this->validPojokHealingPayload([
            'periode' => 'JAN - DES',
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('JAN - DES', $record->fresh()->periode);
        $this->assertDatabaseHas('audit_logs', ['event' => 'innovation.pojok-healing.created']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'innovation.pojok-healing.updated']);
    }

    public function test_pgts_allows_nullable_jumlah_sekolah_as_required_for_2022_historical_data(): void
    {
        $user = $this->userWithPermissions(['innovation.manage']);

        $this->actingAs($user)->post('/input-inovasi/pgts', [
            'tahun' => 2022,
            'periode' => 'Tahunan',
            'jumlah_sekolah' => '',
            'total_siswa' => '558',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $record = InovasiPgts::query()->firstOrFail();
        $this->assertSame(2022, $record->tahun);
        $this->assertNull($record->jumlah_sekolah);
        $this->assertSame(558, $record->total_siswa);

        $this->actingAs($user)->delete("/input-inovasi/pgts/{$record->id}")->assertRedirect();
        $this->assertDatabaseCount('inovasi_pgts', 0);
        $this->assertDatabaseHas('audit_logs', ['event' => 'innovation.pgts.deleted']);
    }

    public function test_remaining_three_forms_parse_thousand_separators_into_pure_integers_and_export_cleanly(): void
    {
        $this->seed(RbacSeeder::class);
        $user = $this->userWithPermissions(['innovation.manage']);

        // Form 3: Aplikasi Mutiara Sukma (dot & comma thousand separators)
        $this->actingAs($user)->post('/input-inovasi/mutiara-sukma', [
            'tahun' => 2025,
            'periode' => 'Tahunan',
            'penggunaan_aplikasi' => '1.583.701',
            'penggunaan_pendaftaran_online' => '17,136',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $mutiara = InovasiMutiaraSukma::query()->firstOrFail();
        $this->assertSame(1583701, $mutiara->penggunaan_aplikasi);
        $this->assertSame(17136, $mutiara->penggunaan_pendaftaran_online);

        // Form 4: Fitur Lapor Budir
        $this->actingAs($user)->post('/input-inovasi/lapor-budir', [
            'tahun' => 2026,
            'periode' => 'JAN - JULI',
            'penggunaan_lapor_budir' => '2.450',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $budir = InovasiLaporBudir::query()->firstOrFail();
        $this->assertSame(2450, $budir->penggunaan_lapor_budir);

        // Form 5: SI DOIREG
        $this->actingAs($user)->post('/input-inovasi/si-doireg', [
            'tahun' => 2026,
            'periode' => 'JAN - JUNI',
            'total_produk_hukum' => '325',
            'total_pengakses' => '11.640',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $doireg = InovasiSiDoireg::query()->firstOrFail();
        $this->assertSame(325, $doireg->total_produk_hukum);
        $this->assertSame(11640, $doireg->total_pengakses);

        // Export Excel & CSV endpoints
        $this->actingAs($user)->get('/input-inovasi/mutiara-sukma/ekspor-excel')
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $csv = $this->actingAs($user)->get('/input-inovasi/si-doireg/ekspor-csv')
            ->assertOk();
        $this->assertStringContainsString('11640', $csv->streamedContent());
        $this->assertStringContainsString('JAN - JUNI', $csv->streamedContent());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validPojokHealingPayload(array $overrides = []): array
    {
        return array_merge([
            'tahun' => 2022,
            'periode' => 'Tahunan',
            'jumlah_kegiatan' => 24,
            'jumlah_sasaran' => 711,
            'jk_perempuan' => 417,
            'jk_laki_laki' => 294,
            'usia_4_11' => 23,
            'usia_12_16' => 68,
            'usia_17_25' => 329,
            'usia_26_35' => 150,
            'usia_36_45' => 84,
            'usia_46_55' => 34,
            'usia_56_65' => 23,
            'skrining_depresi' => 110,
            'skrining_cemas' => 145,
            'skrining_somatik' => 88,
            'skrining_kognitif' => 64,
            'skrining_energi' => 72,
            'skrining_rbd' => 19,
            'skrining_napza' => 12,
            'skrining_psikotik' => 9,
            'skrining_ptsd' => 41,
            'skrining_gme' => 53,
        ], $overrides);
    }

    /**
     * @param  array<int, string>  $permissionNames
     */
    private function userWithPermissions(array $permissionNames): User
    {
        $user = User::factory()->create();
        $role = Role::query()->firstOrCreate(['name' => 'inovasi-test-'.implode('-', $permissionNames)], ['label' => 'Inovasi Test']);
        $permissions = collect($permissionNames)->map(fn (string $name) => Permission::query()->firstOrCreate(['name' => $name], ['label' => $name]));
        $role->permissions()->syncWithoutDetaching($permissions->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }
}
