<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use RuntimeException;

/**
 * Self-registration. New accounts always get the default (requester) role;
 * MIS roles can only be granted by an administrator.
 */
class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            ...$this->institutionalRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        $role = Role::findBySlug(config('helpdesk.default_role'))
            ?? throw new RuntimeException('Default role is missing. Run: php artisan db:seed');

        return DB::transaction(function () use ($input, $role) {
            $user = new User([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
                'user_type' => $input['user_type'],
                'sex' => $input['sex'],
                'department_id' => $input['department_id'] ?? null,
                'id_number' => ($input['id_number'] ?? null) ?: null,
                'phone' => ($input['phone'] ?? null) ?: null,
            ]);
            $user->role()->associate($role);
            $user->save();

            app(AuditLogger::class)->log('user.registered', $user, new: [
                'email' => $user->email,
                'role' => $role->slug,
            ], actor: $user);

            return $user;
        });
    }
}
