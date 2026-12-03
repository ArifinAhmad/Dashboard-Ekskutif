<?php

namespace Tests\Feature;

use App\Models\ComplaintManagementReport;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComplaintManagementReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_sub_admin_can_create_update_and_delete_upp_with_derived_totals_and_audit(): void
    {
        $user = $this->qualityManager();
        $payload = $this->payload();
        $this->actingAs($user)->post('/indikator-mutu/upp', $payload + [
            'complaint_type_total' => 999, 'destination_total' => 999, 'media_total' => 999, 'follow_up_total' => 999,
        ])->assertRedirect();

        $report = ComplaintManagementReport::query()->firstOrFail();
        $this->assertSame(10, $report->complaint_type_total);
        $this->assertSame(10, $report->destination_total);
        $this->assertSame(10, $report->media_total);
        $this->assertSame(10, $report->follow_up_total);
        $this->assertSame($user->id, $report->created_by);
        $this->assertDatabaseHas('audit_logs', ['event' => 'upp.created', 'user_id' => $user->id]);

        $updated = $payload;
        $updated['service_complaints'] = 10;
        $updated['destination_service'] = 12;
        $updated['media_qr_wbs'] = 11;
        $updated['follow_up_completed'] = 13;
        $this->actingAs($user)->put("/indikator-mutu/upp/{$report->id}", $updated)->assertRedirect();
        $fresh = $report->fresh();
        $this->assertSame(19, $fresh->complaint_type_total);
        $this->assertSame(19, $fresh->destination_total);
        $this->assertSame(19, $fresh->media_total);
        $this->assertSame(19, $fresh->follow_up_total);
        $this->assertDatabaseHas('audit_logs', ['event' => 'upp.updated', 'user_id' => $user->id]);

        $this->actingAs($user)->delete("/indikator-mutu/upp/{$report->id}")->assertRedirect();
        $this->assertDatabaseCount('complaint_management_reports', 0);
        $this->assertDatabaseHas('audit_logs', ['event' => 'upp.deleted', 'user_id' => $user->id]);
    }

    public function test_upp_validates_unique_period_and_nonnegative_detail_values(): void
    {
        $user = $this->qualityManager();
        ComplaintManagementReport::query()->create($this->payload());
        $payload = $this->payload();
        $payload['media_whatsapp'] = -1;

        $this->actingAs($user)->post('/indikator-mutu/upp', $payload)
            ->assertSessionHasErrors(['quarter', 'media_whatsapp']);
        $this->assertDatabaseCount('complaint_management_reports', 1);
    }

    public function test_upp_rejects_unbalanced_group_totals(): void
    {
        $payload = $this->payload();
        $payload['destination_service'] = 99;

        $this->actingAs($this->qualityManager())->postJson('/indikator-mutu/upp', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['balance']);
    }

    public function test_follow_up_total_may_differ_from_three_primary_balanced_categories(): void
    {
        $payload = $this->payload();
        $payload['follow_up_required'] = 20;
        $payload['follow_up_processing'] = 10;
        $payload['follow_up_completed'] = 5;

        $this->actingAs($this->qualityManager())->postJson('/indikator-mutu/upp', $payload)
            ->assertCreated()
            ->assertJsonPath('report.complaint_type_total', 10)
            ->assertJsonPath('report.destination_total', 10)
            ->assertJsonPath('report.media_total', 10)
            ->assertJsonPath('report.follow_up_total', 35);
    }

    public function test_user_without_manage_permission_cannot_access_upp(): void
    {
        $user = $this->userWithPermissions(['quality.view']);
        $this->actingAs($user)->get('/indikator-mutu/upp')->assertForbidden();
        $this->actingAs($user)->post('/indikator-mutu/upp', [])->assertForbidden();
    }

    public function test_upp_form_matches_prd_sections_and_table_actions(): void
    {
        $report = ComplaintManagementReport::query()->create($this->payload());
        $this->actingAs($this->qualityManager())->get('/indikator-mutu/upp?year=2026')
            ->assertOk()
            ->assertSee('FORM INPUT DATA UPP', false)
            ->assertSee('data-upp-vue-root', false)
            ->assertSee('data-upp-initial-state', false)
            ->assertSee('"complaint_type_total":10', false)
            ->assertSee('"destination_total":10', false)
            ->assertSee('"media_total":10', false)
            ->assertSee('"follow_up_total":10', false);
    }

    public function test_upp_json_lookup_returns_existing_data_and_report_array(): void
    {
        $report = ComplaintManagementReport::query()->create($this->payload());

        $this->actingAs($this->qualityManager())
            ->getJson('/indikator-mutu/upp/data?year=2026&quarter=1')
            ->assertOk()
            ->assertJsonPath('report.id', $report->id)
            ->assertJsonPath('report.service_complaints', 1)
            ->assertJsonPath('report.complaint_type_total', 10)
            ->assertJsonPath('count', 1)
            ->assertJsonPath('reports.0.period_label', 'Triwulan 1')
            ->assertJsonFragment(['quarter' => 1]);
    }

    public function test_upp_vue_submit_returns_json_and_updated_reports_without_redirect(): void
    {
        $user = $this->qualityManager();

        $response = $this->actingAs($user)->postJson('/indikator-mutu/upp', $this->payload());

        $response->assertCreated()
            ->assertJsonPath('message', 'Data Unit Pengelolaan Pengaduan berhasil disimpan.')
            ->assertJsonPath('report.media_total', 10)
            ->assertJsonPath('count', 1)
            ->assertJsonPath('reports.0.period_label', 'Triwulan 1');
        $this->assertDatabaseHas('audit_logs', ['event' => 'upp.created', 'user_id' => $user->id]);
    }

    public function test_upp_vue_delete_returns_updated_reports_without_redirect(): void
    {
        $user = $this->qualityManager();
        $report = ComplaintManagementReport::query()->create($this->payload());

        $this->actingAs($user)->deleteJson("/indikator-mutu/upp/{$report->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Data Unit Pengelolaan Pengaduan berhasil dihapus.')
            ->assertJsonPath('count', 0)
            ->assertJsonPath('reports', []);
    }

    public function test_upp_page_mounts_form_upp_vue_component_without_jquery_or_inline_executable_script(): void
    {
        $this->actingAs($this->qualityManager())->get('/indikator-mutu/upp?year=2026')
            ->assertOk()
            ->assertSee('data-upp-vue-root', false)
            ->assertSee('data-upp-initial-state', false)
            ->assertDontSee('jquery', false)
            ->assertDontSee('<script>', false);
    }

    private function payload(): array
    {
        return [
            'year' => 2026, 'quarter' => 1,
            'service_complaints' => 1, 'whistleblowing_system' => 2, 'gratification_control' => 3, 'conflict_of_interest' => 4,
            'destination_service' => 3, 'destination_support' => 3, 'destination_administration' => 4,
            'media_suggestion_box' => 1, 'media_direct' => 1, 'media_ppid_social' => 1, 'media_upp_link' => 1,
            'media_whatsapp' => 1, 'media_jkn_mobile' => 1, 'media_google_review' => 1, 'media_sp4n_lapor' => 1, 'media_qr_wbs' => 2,
            'follow_up_required' => 3, 'follow_up_processing' => 3, 'follow_up_completed' => 4,
        ];
    }

    private function qualityManager(): User
    {
        return $this->userWithPermissions(['quality-indicator.manage']);
    }

    private function userWithPermissions(array $permissionNames): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'upp-test-'.str()->random(6), 'label' => 'UPP Test']);
        $permissions = collect($permissionNames)->map(fn (string $name) => Permission::query()->firstOrCreate(['name' => $name], ['label' => $name]));
        $role->permissions()->attach($permissions);
        $user->roles()->attach($role);

        return $user;
    }
}
