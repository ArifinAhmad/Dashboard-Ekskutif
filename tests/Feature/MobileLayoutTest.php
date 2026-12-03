<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_layout_contains_mobile_app_navigation(): void
    {
        $user = User::factory()->create();
        $permission = Permission::query()->create(['name' => 'dashboard.view', 'label' => 'Dashboard']);
        $role = Role::query()->create(['name' => 'direksi', 'label' => 'Direksi']);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('viewport-fit=cover', false)
            ->assertSee('data-page-section="dashboard"', false)
            ->assertSee('id="vue-app-layout"', false)
            ->assertSee('id="vue-sidebar"', false)
            ->assertSee('id="vue-topbar"', false)
            ->assertSee('data-frontend-shell', false)
            ->assertSee('data-session-logout', false);
    }
}
