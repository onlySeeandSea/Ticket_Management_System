<?php

use App\Enums\Permission;
use App\Models\TicketCategory;
use App\Services\LoginSheet;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Clients' Login Sheet, generated from transaction records. */
new #[Title('Clients’ Login Sheet')] class extends Component {
    use WithPagination;

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $group = '';

    #[Url(except: '')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize(Permission::LoginSheetView->value);
        $this->from = $this->from ?: today()->toDateString();
        $this->to = $this->to ?: $this->from;
    }

    public function updating(): void
    {
        $this->resetPage();
    }

    public function filters(): array
    {
        return ['from' => $this->from, 'to' => $this->to, 'status' => $this->status, 'group' => $this->group, 'search' => $this->search];
    }

    #[Computed]
    public function rows()
    {
        $this->authorize(Permission::LoginSheetView->value);

        return app(LoginSheet::class)->query($this->filters())->paginate(25);
    }

    #[Computed]
    public function groups()
    {
        return TicketCategory::whereNull('parent_id')->ordered()->get(['id', 'name']);
    }
}; ?>

@php($sheet = app(\App\Services\LoginSheet::class))
<section class="w-full space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Clients’ Login Sheet') }}</flux:heading>
            <flux:subheading>{{ __('Generated automatically from online and walk-in transactions.') }}</flux:subheading>
        </div>
        <div class="flex gap-2">
            <flux:button icon="printer" :href="route('reports.login-sheet.print', $this->filters())" target="_blank">{{ __('Print') }}</flux:button>
            <flux:button icon="arrow-down-tray" :href="route('reports.login-sheet.csv', $this->filters())">{{ __('Export CSV') }}</flux:button>
        </div>
    </div>

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
        <flux:input type="date" wire:model.live="from" :label="__('From')" />
        <flux:input type="date" wire:model.live="to" :label="__('To')" />
        <flux:select wire:model.live="status" :label="__('Status')">
            <flux:select.option value="">{{ __('Any') }}</flux:select.option>
            @foreach (\App\Services\LoginSheet::STATUSES as $s)
                <flux:select.option :value="$s">{{ $s }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="group" :label="__('Service group')">
            <flux:select.option value="">{{ __('All') }}</flux:select.option>
            @foreach ($this->groups as $g)
                <flux:select.option :value="$g->id">{{ $g->name }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :label="__('Search')" :placeholder="__('Name, no., ID…')" />
    </div>

    @if ($this->rows->isEmpty())
        <div class="rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-700">
            <flux:icon.document-text class="mx-auto size-8 text-zinc-400" />
            <flux:heading class="mt-3">{{ __('No transactions in this period') }}</flux:heading>
        </div>
    @else
        <flux:table :paginate="$this->rows">
            <flux:table.columns>
                <flux:table.column>{{ __('Date') }}</flux:table.column>
                <flux:table.column>{{ __('Time') }}</flux:table.column>
                <flux:table.column>{{ __('Trans. No.') }}</flux:table.column>
                <flux:table.column>{{ __('Client Name') }}</flux:table.column>
                <flux:table.column>{{ __('Sex') }}</flux:table.column>
                <flux:table.column>{{ __('Service Availed') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column class="max-lg:hidden">{{ __('Contact No.') }}</flux:table.column>
                <flux:table.column class="max-lg:hidden">{{ __('Client confirmed') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->rows as $ticket)
                    @php($r = $sheet->row($ticket))
                    <flux:table.row :key="$ticket->id">
                        <flux:table.cell class="whitespace-nowrap">{{ $r['date'] }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">{{ $r['time'] }}</flux:table.cell>
                        <flux:table.cell><flux:link :href="route('tickets.show', $ticket)" wire:navigate class="font-mono">{{ $r['number'] }}</flux:link></flux:table.cell>
                        <flux:table.cell class="font-medium">{{ $r['client'] }}</flux:table.cell>
                        <flux:table.cell>{{ $r['sex'] }}</flux:table.cell>
                        <flux:table.cell>{{ $r['service'] }}</flux:table.cell>
                        <flux:table.cell>{{ $r['status'] }}</flux:table.cell>
                        <flux:table.cell class="max-lg:hidden">{{ $r['contact'] }}</flux:table.cell>
                        <flux:table.cell class="max-lg:hidden text-xs text-zinc-500">{{ $r['acknowledged'] ?: '—' }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</section>
