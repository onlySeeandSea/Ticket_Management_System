<?php

use App\Concerns\ProfileValidationRules;
use App\Enums\Permission;
use App\Enums\UserType;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Services\UserAdministration;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Create (route: admin.users.create) or edit (route: admin.users.edit) a user.
 */
new class extends Component {
    use ProfileValidationRules;

    #[Locked]
    public ?int $userId = null;

    public string $name = '';

    public string $email = '';

    public string $user_type = '';

    public string $sex = '';

    public ?int $department_id = null;

    public string $id_number = '';

    public string $phone = '';

    public ?int $role_id = null;

    public bool $is_active = true;

    public function mount(?User $user = null): void
    {
        $this->authorize(Permission::UsersManage->value);

        if ($user?->exists) {
            $this->userId = $user->id;
            $this->fill([
                'name' => $user->name,
                'email' => $user->email,
                'user_type' => $user->user_type?->value ?? '',
                'sex' => $user->sex?->value ?? '',
                'department_id' => $user->department_id,
                'id_number' => $user->id_number ?? '',
                'phone' => $user->phone ?? '',
                'role_id' => $user->role_id,
                'is_active' => $user->is_active,
            ]);
        } else {
            $this->role_id = Role::findBySlug(config('helpdesk.default_role'))?->id;
        }
    }

    public function save(UserAdministration $admin): void
    {
        $this->authorize(Permission::UsersManage->value);

        $this->email = Str::lower(trim($this->email));

        $validated = $this->validate([
            ...$this->profileRules($this->userId),
            ...$this->institutionalRules($this->userId, selfService: false),
            // Admins may leave department empty (e.g. external contractors).
            'department_id' => ['nullable', 'integer', Rule::exists(Department::class, 'id')->whereNull('deleted_at')],
            'role_id' => ['required', 'integer', Rule::exists(Role::class, 'id')],
            'is_active' => ['boolean'],
        ]);

        $role = Role::findOrFail($validated['role_id']);
        $profile = collect($validated)->only(['name', 'email', 'user_type', 'sex', 'department_id', 'id_number', 'phone'])
            ->map(fn ($v) => $v === '' ? null : $v)
            ->all();

        if ($this->userId) {
            $admin->update(User::findOrFail($this->userId), $profile, $role, $this->is_active, Auth::user());
            unset($this->recentActivity);
            Flux::toast(variant: 'success', text: __('User updated.'));

            return;
        }

        $user = $admin->create($profile, $role, Auth::user());
        Flux::toast(variant: 'success', text: __('User created. A password setup link was emailed to :email.', ['email' => $user->email]));
        $this->redirectRoute('admin.users.edit', $user, navigate: true);
    }

    #[Computed]
    public function roles()
    {
        return Role::orderBy('id')->get();
    }

    #[Computed]
    public function departments()
    {
        return Department::orderBy('name')->get(['id', 'name', 'is_active']);
    }

    #[Computed]
    public function isSelf(): bool
    {
        return $this->userId !== null && $this->userId === Auth::id();
    }

    #[Computed]
    public function recentActivity()
    {
        if (! $this->userId) {
            return collect();
        }

        return AuditLog::with('user')
            ->where('auditable_type', (new User)->getMorphClass())
            ->where('auditable_id', $this->userId)
            ->latest('id')
            ->limit(10)
            ->get();
    }

    public function render()
    {
        return $this->view()->title($this->userId ? __('Edit user') : __('New user'));
    }
}; ?>

<section class="w-full max-w-3xl space-y-6">
    <div>
        <flux:button variant="ghost" size="sm" icon="arrow-left" :href="route('admin.users.index')" wire:navigate class="-ms-2">
            {{ __('Users') }}
        </flux:button>
        <flux:heading size="xl" level="1" class="mt-2">{{ $userId ? __('Edit user') : __('New user') }}</flux:heading>
        @unless ($userId)
            <flux:subheading>{{ __('The user will receive an email link to set their own password.') }}</flux:subheading>
        @endunless
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:fieldset>
            <flux:legend>{{ __('Account') }}</flux:legend>
            <div class="grid gap-6 sm:grid-cols-2">
                <flux:input wire:model="name" :label="__('Full name')" required />
                <flux:input wire:model="email" :label="__('Institutional email')" type="email" required />
                <flux:select wire:model="user_type" :label="__('Account type')" required>
                    <flux:select.option value="">{{ __('Select…') }}</flux:select.option>
                    @foreach (UserType::cases() as $type)
                        <flux:select.option :value="$type->value">{{ $type->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="sex" :label="__('Sex')">
                    <flux:select.option value="">{{ __('Not specified') }}</flux:select.option>
                    @foreach (\App\Enums\Sex::cases() as $s)
                        <flux:select.option :value="$s->value">{{ $s->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="department_id" :label="__('Department / Office')">
                    <flux:select.option value="">{{ __('None') }}</flux:select.option>
                    @foreach ($this->departments as $d)
                        <flux:select.option :value="$d->id">{{ $d->name }}{{ $d->is_active ? '' : ' ('.__('inactive').')' }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="id_number" :label="__('Student / Employee ID')" />
                <flux:input wire:model="phone" :label="__('Contact number')" type="tel" />
            </div>
        </flux:fieldset>

        <flux:fieldset>
            <flux:legend>{{ __('Access') }}</flux:legend>
            <div class="grid gap-6 sm:grid-cols-2">
                <flux:select wire:model="role_id" :label="__('Role')" required :disabled="$this->isSelf"
                    :description="$this->isSelf ? __('You cannot change your own role.') : null">
                    @foreach ($this->roles as $r)
                        <flux:select.option :value="$r->id">{{ $r->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <div class="pt-7">
                    <flux:switch wire:model="is_active" :label="__('Account active')" :disabled="$this->isSelf"
                        :description="__('Deactivated users are signed out and cannot log in.')" />
                </div>
            </div>
            <flux:error name="role_id" />
            <flux:error name="is_active" />
        </flux:fieldset>

        <div class="flex items-center gap-3">
            <flux:button type="submit" variant="primary" data-test="save-user-button">
                {{ $userId ? __('Save changes') : __('Create user') }}
            </flux:button>
            <flux:button variant="ghost" :href="route('admin.users.index')" wire:navigate>{{ __('Cancel') }}</flux:button>
        </div>
    </form>

    @if ($userId)
        <flux:separator />
        <div class="space-y-3">
            <flux:heading size="lg">{{ __('Recent account activity') }}</flux:heading>
            @forelse ($this->recentActivity as $log)
                <div class="flex flex-wrap items-baseline justify-between gap-2 text-sm">
                    <span>
                        <flux:badge size="sm" color="zinc">{{ $log->event }}</flux:badge>
                        <span class="text-zinc-500">{{ __('by') }} {{ $log->user?->name ?? __('system') }}</span>
                    </span>
                    <span class="text-zinc-500" title="{{ $log->created_at }}">{{ $log->created_at->diffForHumans() }}</span>
                </div>
            @empty
                <flux:text>{{ __('No recorded activity yet.') }}</flux:text>
            @endforelse
        </div>
    @endif
</section>
