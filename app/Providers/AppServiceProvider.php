<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthorization();
        $this->configureAuthAuditing();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Every App\Enums\Permission case becomes a Gate ability, so routes can use
     * `->can('users.manage')` and code can use Gate::allows / $user->can().
     * Record-level rules (e.g. "own ticket") live in policies.
     */
    protected function configureAuthorization(): void
    {
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user) => $user->hasPermission($permission));
        }
    }

    protected function configureAuthAuditing(): void
    {
        Event::listen(function (Login $event) {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
                app(AuditLogger::class)->log('auth.login', $event->user, actor: $event->user);
            }
        });

        Event::listen(function (Logout $event) {
            if ($event->user instanceof User) {
                app(AuditLogger::class)->log('auth.logout', $event->user, actor: $event->user);
            }
        });

        Event::listen(function (Failed $event) {
            // Never log the attempted password.
            app(AuditLogger::class)->log(
                'auth.login_failed',
                $event->user instanceof User ? $event->user : null,
                new: ['email' => $event->credentials['email'] ?? null],
                actor: null,
            );
        });

        Event::listen(function (PasswordReset $event) {
            if ($event->user instanceof User) {
                app(AuditLogger::class)->log('auth.password_reset', $event->user, actor: $event->user);
            }
        });
    }
}
