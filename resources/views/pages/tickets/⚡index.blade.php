<?php

use App\Enums\Permission;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Transaction lists.
 *  - route tickets.mine  (/requests): the requester's own requests
 *  - route tickets.index (/transactions): MIS views — queue, assigned to me, all
 */
new class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $scope = '';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $group = '';

    #[Locked]
    public bool $requesterView = false;

    public function mount(): void
    {
        $this->requesterView = request()->routeIs('tickets.mine');
        $allowed = $this->scopes();

        abort_if($allowed === [], 403);

        if (! array_key_exists($this->scope, $allowed)) {
            $this->scope = array_key_first($allowed);
        }
    }

    /** @return array<string, string> scope => label, limited by permission */
    public function scopes(): array
    {
        $user = Auth::user();

        if ($this->requesterView) {
            return $user->can(Permission::TicketsCreate->value) ? ['mine' => __('My requests')] : [];
        }

        return array_filter([
            'queue' => $user->can(Permission::TicketsViewQueue->value) ? __('Queue (unassigned)') : null,
            'assigned' => $user->can(Permission::TicketsClaim->value) ? __('Assigned to me') : null,
            'all' => $user->can(Permission::TicketsViewAll->value) ? __('All transactions') : null,
        ]);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['scope', 'search', 'status', 'group'], true)) {
            $this->resetPage();
        }
    }

    #[Computed]
    public function tickets()
    {
        $user = Auth::user();
        abort_unless(array_key_exists($this->scope, $this->scopes()), 403);

        return Ticket::query()
            ->visibleTo($user)
            ->with(['category.parent', 'assignee', 'priority'])
            ->when($this->scope === 'mine', fn (Builder $q) => $q->where('requester_id', $user->id))
            ->when($this->scope === 'queue', fn (Builder $q) => $q->unassigned()->open())
            ->when($this->scope === 'assigned', fn (Builder $q) => $q->where('assigned_to_id', $user->id))
            ->when($this->status === 'open', fn (Builder $q) => $q->open())
            ->when($this->status !== '' && $this->status !== 'open', fn (Builder $q) => $q->where('status', $this->status))
            ->when($this->group !== '', fn (Builder $q) => $q->whereHas('category', fn ($c) => $c->where('parent_id', (int) $this->group)))
            ->when(trim($this->search) !== '', function (Builder $q) {
                $term = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($this->search)).'%';
                $q->where(fn (Builder $q) => $q->where('ticket_number', 'like', $term)
                    ->orWhere('subject', 'like', $term)
                    ->orWhere('client_last_name', 'like', $term)
                    ->orWhere('client_first_name', 'like', $term)
                    ->orWhere('client_id_number', 'like', $term));
            })
            // Queue: oldest first (first come, first served). Elsewhere: newest first.
            ->when($this->scope === 'queue', fn (Builder $q) => $q->orderBy('created_at'), fn (Builder $q) => $q->latest())
            ->paginate(15);
    }

    #[Computed]
    public function groups()
    {
        return TicketCategory::whereNull('parent_id')->ordered()->get(['id', 'name']);
    }

    public function render()
    {
        return $this->view()->title($this->requesterView ? __('My requests') : __('Transactions'));
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ $requesterView ? __('My requests') : __('Transactions') }}</flux:heading>
            <flux:subheading>
                {{ $requesterView ? __('Track the status of your requests to the MIS office.') : __('Requests and walk-in transactions handled by the MIS office.') }}
            </flux:subheading>
        </div>
        <div class="flex gap-2">
            @if ($requesterView)
                <flux:button variant="primary" icon="plus" :href="route('tickets.create')" wire:navigate>{{ __('New request') }}</flux:button>
            @else
                @can('tickets.claim')
                    <flux:button variant="primary" icon="user-plus" :href="route('tickets.walk-in')" wire:navigate>{{ __('Log walk-in') }}</flux:button>
                @endcan
            @endif
        </div>
    </div>

    @if (count($this->scopes()) > 1)
        <flux:radio.group wire:model.live="scope" variant="segmented" size="sm" class="max-w-full overflow-x-auto">
            @foreach ($this->scopes() as $key => $label)
                <flux:radio :value="$key" :label="$label" />
            @endforeach
        </flux:radio.group>
    @endif

    <div class="grid gap-3 sm:grid-cols-3">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :label="__('Search')"
            :placeholder="$requesterView ? __('Transaction no. or summary…') : __('No., client name, ID no.…')" />
        <flux:select wire:model.live="status" :label="__('Status')">
            <flux:select.option value="">{{ __('Any status') }}</flux:select.option>
            <flux:select.option value="open">{{ __('Open (not yet completed)') }}</flux:select.option>
            @foreach (TicketStatus::cases() as $s)
                <flux:select.option :value="$s->value">{{ $s->label() }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="group" :label="__('Transaction type')">
            <flux:select.option value="">{{ __('All types') }}</flux:select.option>
            @foreach ($this->groups as $g)
                <flux:select.option :value="$g->id">{{ $g->name }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    @if ($this->tickets->isEmpty())
        <div class="rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-700">
            <flux:icon.inbox class="mx-auto size-8 text-zinc-400" />
            <flux:heading class="mt-3">
                @if ($search !== '' || $status !== '' || $group !== '')
                    {{ __('No transactions match these filters') }}
                @elseif ($scope === 'queue')
                    {{ __('The queue is clear — no unassigned transactions.') }}
                @elseif ($scope === 'mine')
                    {{ __('You have not submitted any requests yet') }}
                @else
                    {{ __('No transactions yet') }}
                @endif
            </flux:heading>
            @if ($scope === 'mine' && $search === '' && $status === '' && $group === '')
                <flux:button variant="primary" size="sm" class="mt-4" :href="route('tickets.create')" wire:navigate>{{ __('Submit your first request') }}</flux:button>
            @endif
        </div>
    @else
        <flux:table :paginate="$this->tickets">
            <flux:table.columns>
                <flux:table.column>{{ __('Transaction No.') }}</flux:table.column>
                <flux:table.column class="max-sm:hidden">{{ __('Date / Time') }}</flux:table.column>
                @unless ($requesterView)
                    <flux:table.column>{{ __('Client') }}</flux:table.column>
                @endunless
                <flux:table.column>{{ __('Transaction type') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column class="max-md:hidden">{{ __('Assisted by') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->tickets as $ticket)
                    <flux:table.row :key="$ticket->id">
                        <flux:table.cell>
                            <flux:link :href="route('tickets.show', $ticket)" wire:navigate class="font-mono text-sm font-medium">{{ $ticket->ticket_number }}</flux:link>
                            @if ($ticket->priority && $ticket->priority->level >= 3)
                                <flux:badge size="sm" :color="$ticket->priority->color" class="ms-1">{{ $ticket->priority->name }}</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="max-sm:hidden whitespace-nowrap text-zinc-500">{{ $ticket->created_at->format('Y/m/d g:i A') }}</flux:table.cell>
                        @unless ($requesterView)
                            <flux:table.cell>
                                <div class="font-medium text-zinc-800 dark:text-white">{{ $ticket->client_name }}</div>
                                <div class="text-xs text-zinc-500">{{ $ticket->client_type?->label() }}{{ match ($ticket->source) { \App\Enums\TicketSource::Staff => ' · '.__('walk-in'), \App\Enums\TicketSource::Guest => ' · '.__('not logged in'), default => '' } }}</div>
                            </flux:table.cell>
                        @endunless
                        <flux:table.cell>
                            <div class="text-zinc-800 dark:text-zinc-100">{{ $ticket->category?->name }}</div>
                            <div class="text-xs text-zinc-500">{{ $ticket->category?->parent?->name }}</div>
                        </flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$ticket->status->color()">{{ $ticket->status->label() }}</flux:badge>
                        </flux:table.cell>
                        <flux:table.cell class="max-md:hidden text-zinc-600 dark:text-zinc-300">{{ $ticket->assignee?->name ?? '—' }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</section>
