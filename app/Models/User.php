<?php

namespace App\Models;

use App\Enums\Permission as PermissionEnum;
use App\Enums\RoleSlug;
use App\Enums\Sex;
use App\Enums\UserType;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * `role_id` and `is_active` are intentionally NOT fillable: they may only be
 * changed through explicit administrator actions (see UserAdministration).
 */
#[Fillable(['name', 'email', 'password', 'department_id', 'user_type', 'sex', 'id_number', 'phone'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, SoftDeletes, TwoFactorAuthenticatable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'user_type' => UserType::class,
            'sex' => Sex::class,
        ];
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }

    public function identities(): HasMany
    {
        return $this->hasMany(UserIdentity::class);
    }

    public function discordAccount(): HasOne
    {
        return $this->hasOne(DiscordAccount::class);
    }

    public function requestedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'requester_id');
    }

    public function assignedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'assigned_to_id');
    }

    public function hasRole(RoleSlug ...$roles): bool
    {
        foreach ($roles as $role) {
            if ($this->role?->isRole($role)) {
                return true;
            }
        }

        return false;
    }

    /** Whether the user belongs to the MIS office (staff, supervisor, admin). */
    public function isMis(): bool
    {
        return (bool) $this->role?->slugEnum()?->isMis();
    }

    public function hasPermission(PermissionEnum|string $permission): bool
    {
        if (! $this->is_active) {
            return false;
        }

        // Loaded once per user instance; subsequent checks are in-memory.
        $this->loadMissing('role.permissions');

        return (bool) $this->role?->hasPermission($permission);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** Users who can be assigned tickets. */
    public function scopeMisStaff(Builder $query): void
    {
        $query->whereHas('role.permissions', fn (Builder $q) => $q->where('name', PermissionEnum::TicketsClaim->value));
    }
}
