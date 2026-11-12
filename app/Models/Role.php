<?php

namespace App\Models;

use App\Enums\Permission as PermissionEnum;
use App\Enums\RoleSlug;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['slug', 'name', 'description'])]
class Role extends Model
{
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function slugEnum(): ?RoleSlug
    {
        return RoleSlug::tryFrom($this->slug);
    }

    public function isRole(RoleSlug $role): bool
    {
        return $this->slug === $role->value;
    }

    public function hasPermission(PermissionEnum|string $permission): bool
    {
        $name = $permission instanceof PermissionEnum ? $permission->value : $permission;

        return $this->permissions->contains('name', $name);
    }

    public static function findBySlug(RoleSlug|string $slug): ?self
    {
        return static::where('slug', $slug instanceof RoleSlug ? $slug->value : $slug)->first();
    }
}
