<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Simrs\ReadOnlySimrs;
use App\Services\Simrs\ReportManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class QualityReportVueTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_quality_reports_render_support_vue_dashboard(): void
    {
        $user = User::factory()->create();
        $permission = Permission::query()->create(['name' => 'quality.view', 'label' => 'Mutu']);
        $role = Role::query()->create(['name' => 'mutu-viewer', 'label' => 'Mutu Viewer']);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        foreach (array_keys(config('reports.mutu.reports')) as $report) {
            $this->mock(ReadOnlySimrs::class, fn (MockInterface $mock) => $mock->shouldReceive('healthy')->once()->andReturnTrue());
            $this->mock(ReportManager::class, function (MockInterface $mock): void {
                $result = [
                    'summary' => ['Jumlah layanan' => 12],
                    'sections' => [[
                        'title' => 'Ringkasan Mutu',
                        'columns' => ['label' => 'Kategori', 'total' => 'Jumlah'],
                        'formats' => ['total' => 'number'],
                        'rows' => collect([(object) ['label' => 'Sesuai', 'total' => 12]]),
                    ]],
                ];
                $mock->shouldReceive('has')->once()->andReturnFalse();
                $mock->shouldReceive('get')->once()->andReturn($result);
            });

            $this->actingAs($user)->get("/laporan/mutu/{$report}?from=2026-11-01&to=2026-11-30")
                ->assertOk()
                ->assertSee('data-support-report-vue-root', false)
                ->assertSee('data-support-report-initial-state', false)
                ->assertSee('"module":"mutu"', false)
                ->assertSee('Ringkasan Mutu', false)
                ->assertDontSee('data-load-more-table', false);

            $this->forgetMock(ReadOnlySimrs::class);
            $this->forgetMock(ReportManager::class);
        }
    }
}
