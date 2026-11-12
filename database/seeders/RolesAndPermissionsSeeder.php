<?php

namespace Database\Seeders;

use App\Enums\Permission as PermissionEnum;
use App\Enums\RoleSlug;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Idempotent. Safe to run on every deploy:
 *  - creates any permission added to App\Enums\Permission
 *  - removes permissions no longer in the enum
 *  - creates missing built-in roles with their default permissions
 *  - grants a NEWLY added permission to built-in roles whose defaults include it
 *  - NEVER overwrites permission sets an administrator has customised,
 *    except that the administrator role always keeps every permission.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $newlyAdded = [];
            foreach (PermissionEnum::cases() as $case) {
                $permission = Permission::updateOrCreate(
                    ['name' => $case->value],
                    ['label' => $case->label(), 'group' => $case->group()],
                );
                if ($permission->wasRecentlyCreated) {
                    $newlyAdded[] = $case;
                }
            }

            Permission::whereNotIn('name', array_column(PermissionEnum::cases(), 'value'))->delete();

            $ids = Permission::pluck('id', 'name');

            foreach (RoleSlug::cases() as $slug) {
                $role = Role::firstOrCreate(
                    ['slug' => $slug->value],
                    ['name' => $slug->label(), 'description' => $slug->description()],
                );

                $defaults = PermissionEnum::defaultsFor($slug);

                // New role, or the administrator: grant the full default set.
                // Existing role: only grant permissions that didn't exist before this run,
                // so administrator customisations of existing permissions are preserved.
                $grant = ($role->wasRecentlyCreated || $slug === RoleSlug::Administrator)
                    ? $defaults
                    : array_filter($defaults, fn ($p) => in_array($p, $newlyAdded, true));

                if ($grant !== []) {
                    $role->permissions()->syncWithoutDetaching(
                        collect($grant)->map(fn ($p) => $ids[$p->value])->all()
                    );
                }
            }
        });
    }
}
