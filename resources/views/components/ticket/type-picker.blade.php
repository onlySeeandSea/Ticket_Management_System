{{--
    Transaction Type picker laid out like the paper Transactions Form (FM-TM-MIS-03):
    one column per group (PORTAL / ACCOUNTS / OTHERS / SERVICE REQUEST).
    Props: $groups (TicketCategory groups with ->children), $model (wire:model property).
--}}
@props(['groups', 'model' => 'category_id'])

<fieldset {{ $attributes->merge(['class' => 'space-y-3']) }}>
    <legend class="text-sm font-semibold italic text-zinc-800 dark:text-zinc-100">{{ __('Transaction Type:') }}</legend>
    <div class="grid gap-x-6 gap-y-5 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($groups as $group)
            <div role="radiogroup" aria-labelledby="group-{{ $group->id }}">
                <div id="group-{{ $group->id }}" class="mb-2 text-xs font-bold uppercase tracking-wide text-zinc-700 dark:text-zinc-200">{{ $group->name }}:</div>
                <div class="space-y-1.5">
                    @foreach ($group->children as $type)
                        <label class="flex cursor-pointer items-start gap-2 rounded-md px-1.5 py-1 text-sm hover:bg-zinc-100 has-[:checked]:bg-blue-50 has-[:checked]:font-medium has-[:checked]:text-blue-900 dark:hover:bg-zinc-800 dark:has-[:checked]:bg-blue-950 dark:has-[:checked]:text-blue-100">
                            <input type="radio" wire:model.live="{{ $model }}" value="{{ $type->id }}" name="{{ $model }}"
                                class="mt-0.5 size-4 shrink-0 accent-blue-700" />
                            <span>{{ $type->name }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
    <flux:error :name="$model" />
</fieldset>
