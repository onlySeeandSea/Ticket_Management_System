<?php

use App\Enums\Permission as PermissionEnum;
use App\Enums\RoleSlug;
use App\Models\Role;
use App\Services\UserAdministration;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Roles & permissions')] class extends Component {
    /** @var array<int, list<string>> role id => permission names */
    public array $matrix = [];

    public function mount(): void
    {
        $this->authorize(PermissionEnum::RolesManage->value);
        $this->loadMatrix();
    }

    private function loadMatrix(): void
    {
        $this->matrix = Role::with('permissions')->orderBy('id')->get()
            ->mapWithKeys(fn (Role $r) => [$r->id => $r->permissions->pluck('name')->values()->all()])
            ->all();
    }

    public function save(int $roleId, UserAdministration $admin): void
    {
        $this->authorize(PermissionEnum::RolesManage->value);

        $role = Role::findOrFail($roleId);
        $admin->syncRolePermissions($role, $this->matrix[$roleId] ?? [], Auth::user());
        $this->loadMatrix();

        Flux::toast(variant: 'success', text: __('Permissions for :role saved.', ['role' => $role->name]));
    }

    #[Computed]
    public function roles()
    {
        return Role::withCount('users')->orderBy('id')->get();
    }

    /** @return array<string, list<PermissionEnum>> */
    #[Computed]
    public function groups(): array
    {
        return collect(PermissionEnum::cases())->groupBy(fn (PermissionEnum $p) => $p->group())->map->all()->all();
    }

    public function isLocked(Role $role, PermissionEnum $permission): bool
    {
        return $role->isRole(RoleSlug::Administrator) && in_array($permission, PermissionEnum::protectedForAdmin(), true);
    }
}; ?>

<section class="w-full space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Roles & permissions') }}</flux:heading>
        <flux:subheading>{{ __('Choose what each role can do. Changes apply immediately to every user with that role and are recorded in the audit log.') }}</flux:subheading>
    </div>

    <flux:error name="permissions" />

    <div class="grid gap-6 xl:grid-cols-2">
        @foreach ($this->roles as $role)
            <div wire:key="role-{{ $role->id }}" class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <flux:heading size="lg">{{ $role->name }}</flux:heading>
                        <flux:text class="mt-1">{{ $role->description }}</flux:text>
                    </div>
                    <flux:badge size="sm">{{ trans_choice(':count user|:count users', $role->users_count) }}</flux:badge>
                </div>

                <div class="mt-5 space-y-5">
                    @foreach ($this->groups as $group => $permissions)
                        <flux:checkbox.group wire:model="matrix.{{ $role->id }}" :label="__($group)">
                            @foreach ($permissions as $permission)
                                <flux:checkbox
                                    :value="$permission->value"
                                    :label="__($permission->label())"
                                    :disabled="$this->isLocked($role, $permission)"
                                />
                            @endforeach
                        </flux:checkbox.group>
                    @endforeach
                </div>

                <div class="mt-5 flex justify-end">
                    <flux:button variant="primary" size="sm" wire:click="save({{ $role->id }})" data-test="save-role-{{ $role->slug }}">
                        {{ __('Save :role', ['role' => $role->name]) }}
                    </flux:button>
                </div>
            </div>
        @endforeach
    </div>
</section>
