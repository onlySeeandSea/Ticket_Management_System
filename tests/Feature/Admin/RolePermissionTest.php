<?php

namespace Tests\Feature\Admin;

use App\Enums\Permission;
use App\Enums\RoleSlug;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_role_permissions_match_the_brief(): void
    {
        $requester = User::factory()->requester()->create();
        $staff = User::factory()->staff()->create();
        $supervisor = User::factory()->supervisor()->create();
        $admin = User::factory()->admin()->create();

        $this->assertTrue($requester->can('tickets.create'));
        $this->assertFalse($requester->can('tickets.view_queue'));
        $this->assertFalse($requester->can('tickets.internal_notes'));

        $this->assertTrue($staff->can('tickets.claim'));
        $this->assertTrue($staff->can('tickets.internal_notes'));
        $this->assertFalse($staff->can('tickets.assign'));
        $this->assertFalse($staff->can('tickets.view_all'));

        $this->assertTrue($supervisor->can('tickets.assign'));
        $this->assertTrue($supervisor->can('tickets.view_all'));
        $this->assertTrue($supervisor->can('reports.view'));
        $this->assertFalse($supervisor->can('users.manage'));

        foreach (Permission::cases() as $permission) {
            $this->assertTrue($admin->can($permission->value), "Admin should have {$permission->value}");
        }
    }

    public function test_admin_can_change_role_permissions_and_it_takes_effect(): void
    {
        $admin = User::factory()->admin()->create();
        $staffRole = Role::findBySlug(RoleSlug::MisStaff);

        $this->actingAs($admin);

        $current = $staffRole->permissions->pluck('name')->all();

        Livewire::test('pages::admin.roles')
            ->set("matrix.{$staffRole->id}", [...$current, Permission::TicketsAssign->value])
            ->call('save', $staffRole->id)
            ->assertHasNoErrors();

        $this->assertTrue(User::factory()->staff()->create()->can('tickets.assign'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'role.permissions_changed', 'auditable_id' => $staffRole->id]);
    }

    public function test_unknown_permission_names_are_ignored(): void
    {
        $admin = User::factory()->admin()->create();
        $requesterRole = Role::findBySlug(RoleSlug::Requester);

        $this->actingAs($admin);

        Livewire::test('pages::admin.roles')
            ->set("matrix.{$requesterRole->id}", ['tickets.create', 'evil.permission'])
            ->call('save', $requesterRole->id);

        $this->assertSame(['tickets.create'], $requesterRole->fresh()->permissions->pluck('name')->all());
    }

    public function test_administrator_role_cannot_lose_user_or_role_management(): void
    {
        $admin = User::factory()->admin()->create();
        $adminRole = Role::findBySlug(RoleSlug::Administrator);

        $this->actingAs($admin);

        Livewire::test('pages::admin.roles')
            ->set("matrix.{$adminRole->id}", [Permission::TicketsCreate->value])
            ->call('save', $adminRole->id)
            ->assertHasErrors('permissions');

        $this->assertTrue($admin->fresh()->can('users.manage'));
        $this->assertTrue($admin->fresh()->can('roles.manage'));
    }

    public function test_non_admins_cannot_save_permissions(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $role = Role::findBySlug(RoleSlug::Requester);

        $this->actingAs($supervisor);

        Livewire::test('pages::admin.roles')->assertForbidden();
    }

    public function test_sync_command_is_idempotent_and_preserves_customisations(): void
    {
        User::factory()->create(); // triggers initial seeding
        $staffRole = Role::findBySlug(RoleSlug::MisStaff);
        $staffRole->permissions()->detach();

        $this->artisan('helpdesk:sync-permissions')->assertSuccessful();
        $this->artisan('helpdesk:sync-permissions')->assertSuccessful();

        $this->assertCount(0, $staffRole->fresh()->permissions, 'Custom (emptied) role permissions must be preserved.');
        $this->assertCount(count(Permission::cases()), Role::findBySlug(RoleSlug::Administrator)->permissions);
    }
}
