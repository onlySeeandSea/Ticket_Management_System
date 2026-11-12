<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Admin pages must be protected at the route AND at the Livewire action
 * level (Livewire actions are separate HTTP requests).
 */
class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public static function adminRoutes(): array
    {
        return [
            'users' => ['admin.users.index'],
            'create user' => ['admin.users.create'],
            'roles' => ['admin.roles'],
            'departments' => ['admin.departments'],
        ];
    }

    #[DataProvider('adminRoutes')]
    public function test_guests_are_redirected_to_login(string $route): void
    {
        $this->get(route($route))->assertRedirect(route('login'));
    }

    #[DataProvider('adminRoutes')]
    public function test_requesters_staff_and_supervisors_are_forbidden(string $route): void
    {
        foreach (['requester', 'staff', 'supervisor'] as $state) {
            $user = User::factory()->{$state}()->create();
            $this->actingAs($user)->get(route($route))->assertForbidden();
        }
    }

    #[DataProvider('adminRoutes')]
    public function test_administrators_can_open_admin_pages(string $route): void
    {
        $this->actingAs(User::factory()->admin()->create())->get(route($route))->assertOk();
    }

    public function test_edit_user_page_is_forbidden_for_non_admins(): void
    {
        $target = User::factory()->create();

        $this->actingAs(User::factory()->supervisor()->create())
            ->get(route('admin.users.edit', $target))
            ->assertForbidden();
    }

    public function test_livewire_components_reject_unauthorized_users_directly(): void
    {
        $this->actingAs(User::factory()->staff()->create());

        Livewire::test('pages::admin.users.index')->assertForbidden();
        Livewire::test('pages::admin.roles')->assertForbidden();
        Livewire::test('pages::admin.departments')->assertForbidden();
    }

    public function test_sidebar_shows_admin_links_only_to_authorized_users(): void
    {
        $this->actingAs(User::factory()->requester()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('admin.users.index'));

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('admin.users.index'))
            ->assertSee(route('admin.roles'))
            ->assertSee(route('admin.departments'));
    }
}
