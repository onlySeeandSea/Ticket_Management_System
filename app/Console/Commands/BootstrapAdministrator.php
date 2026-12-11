<?php

namespace App\Console\Commands;

use App\Enums\RoleSlug;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Non-interactive first-admin creation for hosts without a shell (e.g. Render free tier).
 * Reads HELPDESK_ADMIN_EMAIL / HELPDESK_ADMIN_NAME / HELPDESK_ADMIN_PASSWORD from the
 * environment - never from CLI arguments. Does nothing if the variables are missing or
 * the account already exists, so it is safe to run on every boot.
 */
class BootstrapAdministrator extends Command
{
    protected $signature = 'helpdesk:bootstrap-admin';

    protected $description = 'Create the first System Administrator from HELPDESK_ADMIN_* environment variables';

    public function handle(AuditLogger $audit): int
    {
        $email = Str::lower((string) env('HELPDESK_ADMIN_EMAIL', ''));
        $password = (string) env('HELPDESK_ADMIN_PASSWORD', '');
        $name = (string) env('HELPDESK_ADMIN_NAME', 'System Administrator');

        if ($email === '' || $password === '') {
            $this->line('HELPDESK_ADMIN_EMAIL / HELPDESK_ADMIN_PASSWORD not set; skipping.');

            return self::SUCCESS;
        }

        if (User::withTrashed()->where('email', $email)->exists()) {
            $this->line("{$email} already exists; skipping.");

            return self::SUCCESS;
        }

        $role = Role::findBySlug(RoleSlug::Administrator);
        if (! $role) {
            $this->error('Roles are not seeded yet. Run: php artisan db:seed');

            return self::FAILURE;
        }

        $validator = Validator::make(
            ['email' => $email, 'password' => $password],
            [
                'email' => ['required', 'email', 'max:255'],
                'password' => [Password::min(12)->mixedCase()->numbers()->symbols()],
            ],
        );
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
        $user->role()->associate($role);
        $user->forceFill(['email_verified_at' => now(), 'is_active' => true])->save();

        $audit->log('user.created', $user, new: ['email' => $email, 'role' => $role->slug], actor: null, source: 'cli');

        $this->info("System Administrator {$email} created.");

        return self::SUCCESS;
    }
}
