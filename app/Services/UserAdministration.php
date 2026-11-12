<?php

namespace App\Services;

use App\Enums\Permission as PermissionEnum;
use App\Enums\RoleSlug;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Account and role administration rules, kept out of the UI layer so that the
 * web admin pages, CLI and (later) API all enforce the same safeguards.
 */
class UserAdministration
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Create an account on someone's behalf. The administrator never sets or
     * sees the password: the new user receives a password-setup link.
     *
     * @param  array{name:string,email:string,user_type:string,department_id:?int,id_number:?string,phone:?string}  $data
     */
    public function create(array $data, Role $role, User $actor): User
    {
        $user = DB::transaction(function () use ($data, $role, $actor) {
            $user = new User($data);
            $user->role()->associate($role);
            // Institutional accounts created by MIS are trusted; email ownership is
            // still proven when the user follows the password-setup link.
            $user->forceFill(['is_active' => true, 'email_verified_at' => now()])->save();

            $this->audit->log('user.created', $user, new: [
                'email' => $user->email,
                'role' => $role->slug,
            ], actor: $actor);

            return $user;
        });

        Password::sendResetLink(['email' => $user->email]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $data  profile fields (fillable)
     */
    public function update(User $user, array $data, Role $role, bool $active, User $actor): User
    {
        return DB::transaction(function () use ($user, $data, $role, $active, $actor) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            $this->guardAgainstLockout($user, $role, $active, $actor);

            $oldRole = $user->role?->slug;
            $wasActive = $user->is_active;

            $user->fill($data);
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }
            $user->role()->associate($role);
            $user->is_active = $active;
            $user->save();

            $this->audit->logChanges('user.updated', $user, $actor);

            if ($oldRole !== $role->slug) {
                $this->audit->log('user.role_changed', $user, ['role' => $oldRole], ['role' => $role->slug], $actor);
            }

            if ($wasActive !== $active) {
                $this->audit->log($active ? 'user.activated' : 'user.deactivated', $user, actor: $actor);

                if (! $active) {
                    $this->endSessions($user);
                }
            }

            return $user;
        });
    }

    /**
     * Replace the permission set of a role.
     *
     * @param  list<string>  $permissionNames
     */
    public function syncRolePermissions(Role $role, array $permissionNames, User $actor): void
    {
        $valid = array_column(PermissionEnum::cases(), 'value');
        $permissionNames = array_values(array_intersect($permissionNames, $valid));

        if ($role->isRole(RoleSlug::Administrator)) {
            foreach (PermissionEnum::protectedForAdmin() as $required) {
                if (! in_array($required->value, $permissionNames, true)) {
                    throw ValidationException::withMessages([
                        'permissions' => __('The System Administrator role must keep ":permission".', ['permission' => $required->label()]),
                    ]);
                }
            }
        }

        DB::transaction(function () use ($role, $permissionNames, $actor) {
            $before = $role->permissions()->pluck('name')->sort()->values()->all();

            $role->permissions()->sync(Permission::whereIn('name', $permissionNames)->pluck('id'));

            $after = collect($permissionNames)->sort()->values()->all();

            if ($before !== $after) {
                $this->audit->log('role.permissions_changed', $role, [
                    'permissions' => $before,
                ], [
                    'permissions' => $after,
                ], $actor);
            }
        });

        $role->unsetRelation('permissions');
    }

    /**
     * Prevent an administrator from locking themselves, or everyone, out.
     */
    private function guardAgainstLockout(User $user, Role $newRole, bool $active, User $actor): void
    {
        if ($user->is($actor)) {
            if (! $active) {
                throw ValidationException::withMessages(['is_active' => __('You cannot deactivate your own account.')]);
            }
            if ($user->role_id !== $newRole->id) {
                throw ValidationException::withMessages(['role_id' => __('You cannot change your own role.')]);
            }
        }

        $isAdmin = $user->role?->isRole(RoleSlug::Administrator) && $user->is_active;
        $staysAdmin = $newRole->isRole(RoleSlug::Administrator) && $active;

        if ($isAdmin && ! $staysAdmin) {
            $otherActiveAdmins = User::active()
                ->whereKeyNot($user->id)
                ->whereHas('role', fn ($q) => $q->where('slug', RoleSlug::Administrator->value))
                ->lockForUpdate()
                ->count();

            if ($otherActiveAdmins === 0) {
                throw ValidationException::withMessages(['role_id' => __('At least one active System Administrator is required.')]);
            }
        }
    }

    private function endSessions(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }

        $user->forceFill(['remember_token' => null])->saveQuietly();
    }
}
