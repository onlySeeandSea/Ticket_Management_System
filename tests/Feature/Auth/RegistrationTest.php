<?php

namespace Tests\Feature\Auth;

use App\Enums\RoleSlug;
use App\Models\Department;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::registration());

        // Roles must exist so new accounts receive the default role.
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get(route('register'));

        $response->assertOk();
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'John Doe',
            'email' => 'test@example.com',
            'user_type' => 'student',
            'sex' => 'F',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();
    }

    public function test_new_users_always_receive_the_requester_role(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'user_type' => 'faculty',
            'sex' => 'F',
            // Attempted privilege escalation via extra form fields:
            'role_id' => 999,
            'is_active' => '1',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasNoErrors();

        $user = User::where('email', 'jane@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole(RoleSlug::Requester));
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.registered', 'auditable_id' => $user->id]);
    }

    public function test_department_is_required_when_departments_exist(): void
    {
        $department = Department::factory()->create();

        $this->post(route('register.store'), [
            'name' => 'No Dept',
            'email' => 'nodept@example.com',
            'user_type' => 'non_academic',
            'sex' => 'F',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors('department_id');

        $this->post(route('register.store'), [
            'name' => 'Has Dept',
            'email' => 'hasdept@example.com',
            'user_type' => 'non_academic',
            'sex' => 'F',
            'department_id' => $department->id,
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasNoErrors();
    }

    public function test_registration_is_restricted_to_institutional_domains(): void
    {
        config(['helpdesk.allowed_email_domains' => ['university.edu.ph']]);

        $this->post(route('register.store'), [
            'name' => 'Outsider',
            'email' => 'outsider@gmail.com',
            'user_type' => 'student',
            'sex' => 'F',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }
}
