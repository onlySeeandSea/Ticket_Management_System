<?php

use App\Enums\Permission;
use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Users')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $role = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $department = '';

    public function mount(): void
    {
        $this->authorize(Permission::UsersManage->value);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'role', 'status', 'department'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'role', 'status', 'department');
        $this->resetPage();
    }

    #[Computed]
    public function users()
    {
        $this->authorize(Permission::UsersManage->value);

        return User::query()
            ->with(['role', 'department'])
            ->when($this->search !== '', function (Builder $q) {
                $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $this->search).'%';
                $q->where(fn (Builder $q) => $q->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('id_number', 'like', $term));
            })
            ->when($this->role !== '', fn (Builder $q) => $q->whereHas('role', fn ($r) => $r->where('slug', $this->role)))
            ->when($this->status === 'active', fn (Builder $q) => $q->where('is_active', true))
            ->when($this->status === 'inactive', fn (Builder $q) => $q->where('is_active', false))
            ->when($this->department !== '', fn (Builder $q) => $q->where('department_id', (int) $this->department))
            ->orderBy('name')
            ->paginate(15);
    }

    #[Computed]
    public function roles()
    {
        return Role::orderBy('id')->get();
    }

    #[Computed]
    public function departments()
    {
        return Department::orderBy('name')->get(['id', 'name']);
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Users') }}</flux:heading>
            <flux:subheading>{{ __('Manage accounts, roles, and access.') }}</flux:subheading>
        </div>
        <flux:button variant="primary" icon="plus" :href="route('admin.users.create')" wire:navigate>
            {{ __('New user') }}
        </flux:button>
    </div>

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search name, email, ID…')" :label="__('Search')" />
        <flux:select wire:model.live="role" :label="__('Role')">
            <flux:select.option value="">{{ __('All roles') }}</flux:select.option>
            @foreach ($this->roles as $r)
                <flux:select.option :value="$r->slug">{{ $r->name }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="department" :label="__('Department')">
            <flux:select.option value="">{{ __('All departments') }}</flux:select.option>
            @foreach ($this->departments as $d)
                <flux:select.option :value="$d->id">{{ $d->name }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="status" :label="__('Status')">
            <flux:select.option value="">{{ __('Any status') }}</flux:select.option>
            <flux:select.option value="active">{{ __('Active') }}</flux:select.option>
            <flux:select.option value="inactive">{{ __('Deactivated') }}</flux:select.option>
        </flux:select>
    </div>

    @if ($this->users->isEmpty())
        <div class="rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-700">
            <flux:icon.users class="mx-auto size-8 text-zinc-400" />
            <flux:heading class="mt-3">{{ __('No users match these filters') }}</flux:heading>
            @if ($search !== '' || $role !== '' || $status !== '' || $department !== '')
                <flux:button variant="subtle" size="sm" class="mt-3" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
            @endif
        </div>
    @else
        <flux:table :paginate="$this->users">
            <flux:table.columns>
                <flux:table.column>{{ __('Name') }}</flux:table.column>
                <flux:table.column class="max-md:hidden">{{ __('Department') }}</flux:table.column>
                <flux:table.column>{{ __('Role') }}</flux:table.column>
                <flux:table.column class="max-sm:hidden">{{ __('Status') }}</flux:table.column>
                <flux:table.column class="max-lg:hidden">{{ __('Last login') }}</flux:table.column>
                <flux:table.column><span class="sr-only">{{ __('Actions') }}</span></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->users as $user)
                    <flux:table.row :key="$user->id">
                        <flux:table.cell>
                            <div class="flex items-center gap-3">
                                <flux:avatar size="sm" :name="$user->name" :initials="$user->initials()" />
                                <div class="min-w-0">
                                    <div class="truncate font-medium text-zinc-800 dark:text-white">{{ $user->name }}</div>
                                    <div class="truncate text-xs text-zinc-500">{{ $user->email }}</div>
                                </div>
                            </div>
                        </flux:table.cell>
                        <flux:table.cell class="max-md:hidden">{{ $user->department?->name ?? '—' }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$user->isMis() ? 'indigo' : 'zinc'">{{ $user->role?->name }}</flux:badge>
                        </flux:table.cell>
                        <flux:table.cell class="max-sm:hidden">
                            @if ($user->is_active)
                                <flux:badge size="sm" color="green">{{ __('Active') }}</flux:badge>
                            @else
                                <flux:badge size="sm" color="red">{{ __('Deactivated') }}</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="max-lg:hidden whitespace-nowrap text-zinc-500">
                            {{ $user->last_login_at?->diffForHumans() ?? __('Never') }}
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:button size="sm" variant="ghost" icon="pencil-square" :href="route('admin.users.edit', $user)" wire:navigate>
                                {{ __('Edit') }}
                            </flux:button>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</section>
