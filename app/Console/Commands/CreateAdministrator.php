<?php

namespace App\Console\Commands;

use App\Enums\RoleSlug;
use App\Models\Role;
use App\Models\User;
use App\Rules\InstitutionalEmail;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Creates (or promotes) a System Administrator account.
 * The password is always prompted - it is never accepted as a CLI argument,
 * so it doesn't end up in shell history or process lists.
 */
class CreateAdministrator extends Command
{
    protected $signature = 'helpdesk:create-admin {--email= : Administrator email} {--name= : Full name}';

    protected $description = 'Create the first System Administrator account (or promote an existing user)';

    public function handle(AuditLogger $audit): int
    {
        $role = Role::findBySlug(RoleSlug::Administrator);

        if (! $role) {
            $this->error('Roles are not seeded yet. Run: php artisan db:seed');

            return self::FAILURE;
        }

        $email = Str::lower($this->option('email') ?: text('Administrator email', required: true));

        $validator = Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255', new InstitutionalEmail]]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first('email'));

            return self::FAILURE;
        }

        $user = User::withTrashed()->where('email', $email)->first();

        if ($user) {
            if (! $this->confirm("{$email} already exists. Promote this account to System Administrator?", true)) {
                return self::FAILURE;
            }

            $old = $user->role?->slug;
            $user->restore();
            $user->role()->associate($role);
            $user->forceFill(['is_active' => true])->save();
            $audit->log('user.role_changed', $user, ['role' => $old], ['role' => $role->slug], actor: null, source: 'cli');
            $this->info("{$email} is now a System Administrator.");

            return self::SUCCESS;
        }

        $name = $this->option('name') ?: text('Full name', required: true);

        $plain = password(
            'Password',
            required: true,
            validate: fn (string $value) => Validator::make(['password' => $value], ['password' => [Password::min(12)->mixedCase()->numbers()->symbols()]])
                ->errors()->first('password') ?: null,
        );

        $user = new User(['name' => $name, 'email' => $email, 'password' => $plain]);
        $user->role()->associate($role);
        $user->forceFill(['email_verified_at' => now(), 'is_active' => true])->save();

        $audit->log('user.created', $user, new: ['email' => $email, 'role' => $role->slug], actor: null, source: 'cli');

        $this->info("System Administrator {$email} created.");

        return self::SUCCESS;
    }
}
