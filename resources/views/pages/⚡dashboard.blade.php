<?php

use App\Enums\Permission;
use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Phase 1 dashboard: account overview for everyone, account statistics for
 * administrators. Ticket metrics are added in Phase 2 once tickets exist.
 * Every number here is computed from the database - no sample figures.
 */
new #[Title('Dashboard')] class extends Component {
    #[Computed]
    public function user(): User
    {
        return Auth::user()->load(['role', 'department']);
    }

    #[Computed]
    public function canManageUsers(): bool
    {
        return Auth::user()->can(Permission::UsersManage->value);
    }

    #[Computed]
    public function accountStats(): array
    {
        if (! $this->canManageUsers) {
            return [];
        }

        return [
            'roles' => Role::withCount(['users' => fn ($q) => $q->where('is_active', true)])->orderBy('id')->get(),
            'active' => User::where('is_active', true)->count(),
            'inactive' => User::where('is_active', false)->count(),
            'departments' => Department::active()->count(),
            'recent' => User::with('role')->latest()->limit(5)->get(),
        ];
    }
}; ?>

<section class="w-full space-y-8">
    <div>
        <flux:heading size="xl" level="1">{{ __('Welcome, :name', ['name' => $this->user->name]) }}</flux:heading>
        <flux:subheading>
            {{ $this->user->role?->name }}@if ($this->user->department) · {{ $this->user->department->name }}@endif
        </flux:subheading>
    </div>

    @if (! $this->user->department_id || ! $this->user->user_type)
        <flux:callout icon="exclamation-triangle" color="amber">
            <flux:callout.heading>{{ __('Complete your profile') }}</flux:callout.heading>
            <flux:callout.text>
                {{ __('Add your account type and department so the MIS office can route and respond to your requests.') }}
            </flux:callout.text>
            <x-slot name="actions">
                <flux:button size="sm" :href="route('profile.edit')" wire:navigate>{{ __('Update profile') }}</flux:button>
            </x-slot>
        </flux:callout>
    @endif

    @if ($this->canManageUsers)
        @php($stats = $this->accountStats)
        <div class="space-y-4">
            <flux:heading size="lg">{{ __('Accounts') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <flux:text>{{ __('Active accounts') }}</flux:text>
                    <div class="mt-1 text-3xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ number_format($stats['active']) }}</div>
                </div>
                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <flux:text>{{ __('Deactivated accounts') }}</flux:text>
                    <div class="mt-1 text-3xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ number_format($stats['inactive']) }}</div>
                </div>
                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <flux:text>{{ __('Active departments') }}</flux:text>
                    <div class="mt-1 text-3xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ number_format($stats['departments']) }}</div>
                </div>
                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <flux:text>{{ __('Active users by role') }}</flux:text>
                    <ul class="mt-2 space-y-1 text-sm">
                        @foreach ($stats['roles'] as $role)
                            <li class="flex justify-between gap-2">
                                <span class="text-zinc-600 dark:text-zinc-300">{{ $role->name }}</span>
                                <span class="font-medium tabular-nums">{{ $role->users_count }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <div class="rounded-xl border border-zinc-200 dark:border-zinc-700">
                <div class="flex items-center justify-between border-b border-zinc-200 px-4 py-3 dark:border-zinc-700">
                    <flux:heading>{{ __('Newest accounts') }}</flux:heading>
                    <flux:link :href="route('admin.users.index')" wire:navigate class="text-sm">{{ __('All users') }}</flux:link>
                </div>
                <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($stats['recent'] as $recent)
                        <li class="flex items-center justify-between gap-3 px-4 py-2.5 text-sm">
                            <span class="truncate">{{ $recent->name }} <span class="text-zinc-500">· {{ $recent->email }}</span></span>
                            <flux:badge size="sm">{{ $recent->role?->name }}</flux:badge>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif
</section>
