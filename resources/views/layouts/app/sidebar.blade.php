<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            {{-- Only links to features that exist are shown; items are filtered by permission. --}}
            <flux:sidebar.nav>
                <flux:sidebar.group :heading="__('Helpdesk')" class="grid">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>
                    @can('tickets.create')
                        <flux:sidebar.item icon="plus-circle" :href="route('tickets.create')" :current="request()->routeIs('tickets.create')" wire:navigate>
                            {{ __('New Request') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="document-text" :href="route('tickets.mine')" :current="request()->routeIs('tickets.mine')" wire:navigate>
                            {{ __('My Requests') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>

                @canany(['tickets.view_queue', 'tickets.claim', 'reports.login_sheet'])
                    <flux:sidebar.group :heading="__('MIS Office')" class="grid">
                        @can('tickets.view_queue')
                            <flux:sidebar.item icon="inbox-stack" :href="route('tickets.index')" :current="request()->routeIs('tickets.index')" wire:navigate>
                                {{ __('Transactions') }}
                            </flux:sidebar.item>
                        @endcan
                        @can('tickets.claim')
                            <flux:sidebar.item icon="user-plus" :href="route('tickets.walk-in')" :current="request()->routeIs('tickets.walk-in')" wire:navigate>
                                {{ __('Log Walk-in') }}
                            </flux:sidebar.item>
                        @endcan
                        @can('reports.login_sheet')
                            <flux:sidebar.item icon="clipboard-document-list" :href="route('reports.login-sheet')" :current="request()->routeIs('reports.login-sheet')" wire:navigate>
                                {{ __('Clients’ Login Sheet') }}
                            </flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endcanany

                @canany(['users.manage', 'roles.manage', 'departments.manage'])
                    <flux:sidebar.group :heading="__('Administration')" class="grid">
                        @can('users.manage')
                            <flux:sidebar.item icon="users" :href="route('admin.users.index')" :current="request()->routeIs('admin.users.*')" wire:navigate>
                                {{ __('Users') }}
                            </flux:sidebar.item>
                        @endcan
                        @can('roles.manage')
                            <flux:sidebar.item icon="shield-check" :href="route('admin.roles')" :current="request()->routeIs('admin.roles')" wire:navigate>
                                {{ __('Roles & Permissions') }}
                            </flux:sidebar.item>
                        @endcan
                        @can('departments.manage')
                            <flux:sidebar.item icon="building-office-2" :href="route('admin.departments')" :current="request()->routeIs('admin.departments')" wire:navigate>
                                {{ __('Departments') }}
                            </flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endcanany
            </flux:sidebar.nav>

            <flux:spacer />

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
