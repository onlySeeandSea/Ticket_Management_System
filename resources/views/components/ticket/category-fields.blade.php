{{-- Dynamic, admin-defined fields for the selected transaction type. Props: $category (with ->fields). --}}
@props(['category'])

@if ($category && $category->fields->isNotEmpty())
    <div {{ $attributes->merge(['class' => 'grid gap-4 sm:grid-cols-2']) }} wire:key="fields-{{ $category->id }}">
        @foreach ($category->fields as $field)
            @php($name = 'details.'.$field->key)
            @switch($field->type)
                @case('select')
                    <flux:select wire:model="{{ $name }}" :label="$field->label" :required="$field->is_required" :description="$field->help_text">
                        <flux:select.option value="">{{ __('Select…') }}</flux:select.option>
                        @foreach ($field->options ?? [] as $option)
                            <flux:select.option :value="$option">{{ $option }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    @break
                @case('textarea')
                    <div class="sm:col-span-2">
                        <flux:textarea wire:model="{{ $name }}" :label="$field->label" :required="$field->is_required" :description="$field->help_text" rows="3" />
                    </div>
                    @break
                @case('number')
                    <flux:input wire:model="{{ $name }}" type="number" min="0" :label="$field->label" :required="$field->is_required" :description="$field->help_text" />
                    @break
                @default
                    <flux:input wire:model="{{ $name }}" :label="$field->label" :required="$field->is_required" :description="$field->help_text" />
            @endswitch
        @endforeach
    </div>
@endif
