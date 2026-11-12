{{-- On-screen header echoing the paper Transactions Form (FM-TM-MIS-03). --}}
@php($form = config('helpdesk.forms.transaction_form'))
<div {{ $attributes->merge(['class' => 'relative flex items-center gap-4 border-b border-zinc-200 pb-4 dark:border-zinc-700']) }}>
    <x-app-logo-icon class="size-14 shrink-0 sm:size-16" />
    <div class="min-w-0 flex-1 text-center">
        <div class="text-lg font-bold tracking-wide text-zinc-900 sm:text-xl dark:text-white">{{ __('TRANSACTIONS FORM') }}</div>
        <div class="text-xs font-medium uppercase text-zinc-600 dark:text-zinc-300">{{ config('helpdesk.institution_name') }}</div>
        <div class="text-xs text-zinc-500">{{ config('helpdesk.campus') ? config('helpdesk.campus').' Campus' : __('Campus') }}</div>
    </div>
    <div class="hidden shrink-0 text-right text-[10px] leading-tight text-zinc-500 sm:block">
        <div class="font-semibold">{{ $form['code'] }}</div>
        <div>{{ $form['revision'] }}</div>
        <div>{{ $form['effectivity'] }}</div>
    </div>
</div>
