<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Simrs\DashboardService;
use App\Services\Simrs\ReadOnlySimrs;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_requires_permission(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/dashboard')->assertForbidden();

        $permission = Permission::query()->create(['name' => 'dashboard.view', 'label' => 'Dashboard']);
        $role = Role::query()->create(['name' => 'direksi', 'label' => 'Direksi']);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        $this->actingAs($user)->get('/dashboard')->assertOk();
    }

    public function test_security_headers_are_attached(): void
    {
        $this->get('/login')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy')
            ->assertHeader('Content-Security-Policy', "default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' https://static.cloudflareinsights.com; connect-src 'self' https://cloudflareinsights.com; img-src 'self' data:; font-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
    }

    public function test_authenticated_layout_does_not_use_inline_scripts(): void
    {
        $user = User::factory()->create();
        $permission = Permission::query()->create(['name' => 'dashboard.view', 'label' => 'Dashboard']);
        $role = Role::query()->create(['name' => 'direksi', 'label' => 'Direksi']);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertDontSee('<script>', false)
            ->assertDontSee('document.documentElement.dataset.theme=', false);
    }

    public function test_super_admin_has_every_permission_without_permission_pivot(): void
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'super-admin', 'label' => 'Super Admin']);
        $user->roles()->attach($role);

        $this->assertTrue($user->hasPermission('permission.yang.baru.dibuat'));
    }

    public function test_direktur_can_access_everything_except_quality_and_innovation_input(): void
    {
        $this->seed(RbacSeeder::class);
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('healthy')->andReturnFalse();
        });
        $this->mock(DashboardService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('get')->andReturn(['dailyRevenue' => collect()]);
            $mock->shouldReceive('statistics')->andReturn(['period' => 'range', 'year' => 2026, 'month' => 12, 'series' => collect(), 'summary' => []]);
        });

        $direktur = $this->userWithSeededRole('direktur');

        $response = $this->actingAs($direktur)->get('/dashboard')->assertOk();
        $shell = $this->shellPayload($response->getContent());
        $this->assertTrue($shell['dashboard']['visible']);
        $this->assertSame(['Pelayanan', 'Penunjang', 'Tata Usaha', 'Mutu'], collect($shell['groups'])->pluck('label')->all());
        $this->assertSame(['Pengguna & Role', 'Pengaturan Dashboard', 'Log Aktivitas & Error'], collect($shell['administration'])->pluck('label')->all());

        $this->actingAs($direktur)->get('/penunjang')->assertOk();
        $this->actingAs($direktur)->get('/laporan/pelayanan/rawat-jalan')->assertOk();
        $this->actingAs($direktur)->get('/laporan/pelayanan/laboratorium')->assertOk();
        $this->actingAs($direktur)->get('/laporan/farmasi/sisa-stok')->assertOk();
        $this->actingAs($direktur)->get('/laporan/kasir/dashboard-pendapatan')->assertOk();
        $this->actingAs($direktur)->get('/laporan/mutu/pelayanan-poli')->assertOk();
        $this->actingAs($direktur)->get('/administrasi/akses')->assertOk();
        $this->actingAs($direktur)->get('/administrasi/pengaturan-dashboard')->assertOk();
        $this->actingAs($direktur)->get('/administrasi/log-aktivitas')->assertOk();

        // Excluded: Input Mutu & Input Data Inovasi
        $this->actingAs($direktur)->get('/indikator-mutu')->assertForbidden();
        $this->actingAs($direktur)->get('/indikator-mutu/upp')->assertForbidden();
        $this->actingAs($direktur)->get('/input-inovasi/pojok-healing')->assertForbidden();
        $this->actingAs($direktur)->post('/input-inovasi/pgts', ['tahun' => 2026, 'total_siswa' => 10])->assertForbidden();
    }

    public function test_penunjang_role_can_only_access_dashboard_and_penunjang_menu(): void
    {
        $this->seed(RbacSeeder::class);
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('healthy')->andReturnFalse();
        });

        $penunjang = $this->userWithSeededRole('penunjang');

        $response = $this->actingAs($penunjang)->get('/dashboard')->assertOk();
        $shell = $this->shellPayload($response->getContent());
        $this->assertTrue($shell['dashboard']['visible']);
        $this->assertSame(['Penunjang'], collect($shell['groups'])->pluck('label')->all());
        $this->assertEmpty($shell['administration']);

        $this->actingAs($penunjang)->get('/penunjang')->assertOk();
        $this->actingAs($penunjang)->get('/laporan/pelayanan/laboratorium')->assertOk();
        $this->actingAs($penunjang)->get('/laporan/farmasi/sisa-stok')->assertOk();

        // Forbidden: Pelayanan, Tata Usaha, Mutu, Input Mutu, Input Inovasi, Administrasi
        $this->actingAs($penunjang)->get('/laporan/pelayanan/rawat-jalan')->assertForbidden();
        $this->actingAs($penunjang)->get('/laporan/pelayanan/rawat-inap')->assertForbidden();
        $this->actingAs($penunjang)->get('/laporan/pelayanan/igd')->assertForbidden();
        $this->actingAs($penunjang)->get('/laporan/pelayanan/radiologi')->assertForbidden();
        $this->actingAs($penunjang)->get('/laporan/kasir/dashboard-pendapatan')->assertForbidden();
        $this->actingAs($penunjang)->get('/laporan/mutu/pelayanan-poli')->assertForbidden();
        $this->actingAs($penunjang)->get('/indikator-mutu')->assertForbidden();
        $this->actingAs($penunjang)->get('/input-inovasi/pojok-healing')->assertForbidden();
        $this->actingAs($penunjang)->get('/administrasi/akses')->assertForbidden();
    }

    public function test_pelayanan_role_can_only_access_dashboard_and_pelayanan_menu(): void
    {
        $this->seed(RbacSeeder::class);
        $this->mock(ReadOnlySimrs::class, function (MockInterface $mock): void {
            $mock->shouldReceive('healthy')->andReturnFalse();
        });

        $pelayanan = $this->userWithSeededRole('pelayanan');

        $response = $this->actingAs($pelayanan)->get('/dashboard')->assertOk();
        $shell = $this->shellPayload($response->getContent());
        $this->assertTrue($shell['dashboard']['visible']);
        $this->assertSame(['Pelayanan'], collect($shell['groups'])->pluck('label')->all());
        $this->assertEmpty($shell['administration']);

        $this->actingAs($pelayanan)->get('/laporan/pelayanan/rawat-jalan')->assertOk();
        $this->actingAs($pelayanan)->get('/laporan/pelayanan/rawat-inap')->assertOk();
        $this->actingAs($pelayanan)->get('/laporan/pelayanan/igd')->assertOk();
        $this->actingAs($pelayanan)->get('/laporan/pelayanan/radiologi')->assertOk();

        // Forbidden: Penunjang (Dashboard Penunjang, Lab, Farmasi), Tata Usaha, Mutu, Input Mutu, Input Inovasi, Administrasi
        $this->actingAs($pelayanan)->get('/penunjang')->assertForbidden();
        $this->actingAs($pelayanan)->get('/laporan/pelayanan/laboratorium')->assertForbidden();
        $this->actingAs($pelayanan)->get('/laporan/farmasi/sisa-stok')->assertForbidden();
        $this->actingAs($pelayanan)->get('/laporan/kasir/dashboard-pendapatan')->assertForbidden();
        $this->actingAs($pelayanan)->get('/laporan/mutu/pelayanan-poli')->assertForbidden();
        $this->actingAs($pelayanan)->get('/indikator-mutu')->assertForbidden();
        $this->actingAs($pelayanan)->get('/input-inovasi/pojok-healing')->assertForbidden();
        $this->actingAs($pelayanan)->get('/administrasi/akses')->assertForbidden();
    }

    private function userWithSeededRole(string $roleName): User
    {
        $user = User::factory()->create();
        $role = Role::query()->where('name', $roleName)->sole();
        $user->roles()->attach($role);

        return $user;
    }

    private function shellPayload(string $html): array
    {
        preg_match('/<script type="application\/json" data-frontend-shell>(.*?)<\/script>/s', $html, $matches);

        return json_decode($matches[1] ?? '{}', true, flags: JSON_THROW_ON_ERROR);
    }
}
