<?php

namespace Tests\Feature\Settings;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $this->actingAs($user = User::factory()->create());

        $this->get(route('profile.edit'))->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.profile')
            ->set('name', 'Test User')
            ->set('email', 'test@example.com')
            ->call('updateProfileInformation');

        $response->assertHasNoErrors();

        $user->refresh();

        $this->assertEquals('Test User', $user->name);
        $this->assertEquals('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_is_stored_in_lowercase_so_the_user_can_still_log_in(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test('pages::settings.profile')
            ->set('name', 'Test User')
            ->set('email', 'Test@Example.com')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $this->assertEquals('test@example.com', $user->refresh()->email);

        $this->post(route('logout'));

        $this->post(route('login.store'), [
            'email' => 'Test@Example.com',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_email_must_be_unique_regardless_of_case(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->actingAs(User::factory()->create());

        Livewire::test('pages::settings.profile')
            ->set('name', 'Test User')
            ->set('email', 'Taken@Example.com')
            ->call('updateProfileInformation')
            ->assertHasErrors(['email']);
    }

    public function test_email_verification_status_is_unchanged_when_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.profile')
            ->set('name', 'Test User')
            ->set('email', $user->email)
            ->call('updateProfileInformation');

        $response->assertHasNoErrors();

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_institutional_details_can_be_updated(): void
    {
        $department = Department::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test('pages::settings.profile')
            ->set('user_type', 'faculty')
            ->set('department_id', $department->id)
            ->set('id_number', 'EMP-2026-001')
            ->set('phone', '+63 912 345 6789')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertSame('faculty', $user->user_type->value);
        $this->assertSame($department->id, $user->department_id);
        $this->assertSame('EMP-2026-001', $user->id_number);
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.profile_updated', 'auditable_id' => $user->id]);
    }

    public function test_users_cannot_escalate_their_own_role_through_the_profile_form(): void
    {
        $user = User::factory()->create();
        $originalRole = $user->role_id;

        $this->actingAs($user);

        // role_id is not a component property, and not mass-assignable on the model.
        $user->fill(['role_id' => 999, 'is_active' => false]);
        $this->assertSame($originalRole, $user->role_id);
        $this->assertTrue($user->is_active);
    }

    public function test_email_outside_institutional_domain_is_rejected(): void
    {
        config(['helpdesk.allowed_email_domains' => ['university.edu.ph']]);
        $user = User::factory()->create(['email' => 'someone@university.edu.ph']);

        $this->actingAs($user);

        Livewire::test('pages::settings.profile')
            ->set('email', 'someone@gmail.com')
            ->call('updateProfileInformation')
            ->assertHasErrors(['email']);

        Livewire::test('pages::settings.profile')
            ->set('email', 'someone@students.university.edu.ph')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();
    }
}
