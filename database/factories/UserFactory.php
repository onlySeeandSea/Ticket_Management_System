<?php

namespace Database\Factories;

use App\Enums\RoleSlug;
use App\Enums\UserType;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'role_id' => fn () => static::roleId(RoleSlug::Requester),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'user_type' => UserType::Student,
            'sex' => fake()->randomElement(['M', 'F']),
            'is_active' => true,
            'remember_token' => Str::random(10),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ];
    }

    /**
     * Resolve a role id, seeding roles and permissions on first use so tests
     * don't each need to call the seeder.
     */
    protected static function roleId(RoleSlug $slug): int
    {
        $role = Role::findBySlug($slug);

        if (! $role) {
            (new RolesAndPermissionsSeeder)->run();
            $role = Role::findBySlug($slug);
        }

        return $role->id;
    }

    public function role(RoleSlug $slug): static
    {
        return $this->state(fn () => [
            'role_id' => static::roleId($slug),
            'user_type' => $slug->isMis() ? UserType::NonAcademic : UserType::Student,
        ]);
    }

    public function requester(): static
    {
        return $this->role(RoleSlug::Requester);
    }

    public function staff(): static
    {
        return $this->role(RoleSlug::MisStaff);
    }

    public function supervisor(): static
    {
        return $this->role(RoleSlug::Supervisor);
    }

    public function admin(): static
    {
        return $this->role(RoleSlug::Administrator);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the model has two-factor authentication configured.
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
