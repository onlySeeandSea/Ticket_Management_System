{{-- Public (not logged-in) pages: account-help request and request tracking. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 antialiased dark:bg-linear-to-b dark:from-neutral-950 dark:to-neutral-900">
        <div class="mx-auto flex min-h-svh w-full max-w-2xl flex-col gap-6 px-4 py-8 sm:py-12">
            <a href="{{ route('login') }}" class="flex flex-col items-center gap-2 text-center font-medium" wire:navigate>
                <x-app-logo-icon class="size-16" />
                <span class="text-sm font-semibold uppercase tracking-wide text-zinc-800 dark:text-zinc-100">{{ config('helpdesk.institution_name') }}</span>
                <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ config('helpdesk.office_name') }} · {{ config('app.name') }}</span>
            </a>
            {{ $slot }}
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
