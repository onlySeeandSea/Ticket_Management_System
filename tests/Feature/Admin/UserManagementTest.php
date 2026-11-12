<?php

namespace Tests\Feature\Admin;

use App\Enums\Permission;
use App\Enums\RoleSlug;
use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    public function test_admin_can_search_and_filter_users(): void
    {
        User::factory()->create(['name' => 'Maria Santos']);
        User::factory()->staff()->create(['name' => 'Jose Rizal']);

        $this->actingAs($this->admin);

        Livewire::test('pages::admin.users.index')
            ->set('search', 'Maria')
            ->assertSee('Maria Santos')
            ->assertDontSee('Jose Rizal')
            ->set('search', '')
            ->set('role', RoleSlug::MisStaff->value)
            ->assertSee('Jose Rizal')
            ->assertDontSee('Maria Santos');
    }

    public function test_admin_can_create_a_user_who_receives_a_password_setup_link(): void
    {
        Notification::fake();
        $department = Department::factory()->create();
        $staffRole = Role::findBySlug(RoleSlug::MisStaff);

        $this->actingAs($this->admin);

        Livewire::test('pages::admin.users.form')
            ->set('name', 'New Technician')
            ->set('email', 'Tech@Example.com')
            ->set('user_type', 'non_academic')
            ->set('department_id', $department->id)
            ->set('role_id', $staffRole->id)
            ->call('save')
            ->assertHasNoErrors();

        $user = User::where('email', 'tech@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole(RoleSlug::MisStaff));
        $this->assertTrue($user->is_active);
        $this->assertNull($user->password, 'Admins must not set passwords for other users.');
        Notification::assertSentTo($user, ResetPassword::class);
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.created', 'auditable_id' => $user->id, 'user_id' => $this->admin->id]);
    }

    public function test_admin_can_change_role_and_it_is_audited(): void
    {
        $user = User::factory()->create();
        $supervisor = Role::findBySlug(RoleSlug::Supervisor);

        $this->actingAs($this->admin);

        Livewire::test('pages::admin.users.form', ['user' => $user])
            ->set('role_id', $supervisor->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue($user->fresh()->hasRole(RoleSlug::Supervisor));
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.role_changed', 'auditable_id' => $user->id]);
    }

    public function test_deactivating_a_user_ends_their_sessions_and_blocks_login(): void
    {
        config(['session.driver' => 'database']); // phpunit.xml uses the array driver by default
        $user = User::factory()->create();
        DB::table('sessions')->insert([
            'id' => 'test-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time(),
        ]);

        $this->actingAs($this->admin);

        Livewire::test('pages::admin.users.form', ['user' => $user])
            ->set('is_active', false)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertFalse($user->fresh()->is_active);
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.deactivated', 'auditable_id' => $user->id]);

        Auth::guard('web')->logout();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_a_deactivated_user_with_a_live_session_is_signed_out(): void
    {
        $user = User::factory()->inactive()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_deactivated_users_lose_all_permissions(): void
    {
        $admin = User::factory()->admin()->inactive()->create();

        $this->assertFalse($admin->hasPermission(Permission::UsersManage));
        $this->assertFalse($admin->can(Permission::UsersManage->value));
    }

    public function test_admin_cannot_deactivate_or_demote_themselves(): void
    {
        $this->actingAs($this->admin);

        Livewire::test('pages::admin.users.form', ['user' => $this->admin])
            ->set('is_active', false)
            ->call('save')
            ->assertHasErrors('is_active');

        Livewire::test('pages::admin.users.form', ['user' => $this->admin])
            ->set('role_id', Role::findBySlug(RoleSlug::Requester)->id)
            ->call('save')
            ->assertHasErrors('role_id');

        $this->assertTrue($this->admin->fresh()->hasRole(RoleSlug::Administrator));
        $this->assertTrue($this->admin->fresh()->is_active);
    }

    public function test_the_last_active_administrator_cannot_be_removed(): void
    {
        // A supervisor who has been granted user management...
        $supervisorRole = Role::findBySlug(RoleSlug::Supervisor);
        $supervisorRole->permissions()->attach(\App\Models\Permission::where('name', Permission::UsersManage->value)->value('id'));
        $supervisor = User::factory()->supervisor()->create();

        $this->actingAs($supervisor);

        // ...still cannot demote the only administrator.
        Livewire::test('pages::admin.users.form', ['user' => $this->admin])
            ->set('role_id', $supervisorRole->id)
            ->call('save')
            ->assertHasErrors('role_id');

        $this->assertTrue($this->admin->fresh()->hasRole(RoleSlug::Administrator));

        // With a second active admin, demotion is allowed.
        User::factory()->admin()->create();

        Livewire::test('pages::admin.users.form', ['user' => $this->admin])
            ->set('role_id', $supervisorRole->id)
            ->call('save')
            ->assertHasNoErrors();
    }

    public function test_duplicate_email_and_id_number_are_rejected(): void
    {
        User::factory()->create(['email' => 'taken@example.com', 'id_number' => '2026-0001']);

        $this->actingAs($this->admin);

        Livewire::test('pages::admin.users.form')
            ->set('name', 'Dup')
            ->set('email', 'TAKEN@example.com')
            ->set('user_type', 'student')
            ->set('id_number', '2026-0001')
            ->set('role_id', Role::findBySlug(RoleSlug::Requester)->id)
            ->call('save')
            ->assertHasErrors(['email', 'id_number']);
    }
}
