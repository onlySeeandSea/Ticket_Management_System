<?php

use App\Enums\Permission;
use App\Enums\TicketResult;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketWorkflow;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One transaction. Every action re-checks TicketPolicy server-side.
 */
new class extends Component {
    #[Locked]
    public int $ticketId;

    public string $message = '';

    public string $note = '';

    // Modal inputs
    public string $result = '';

    public string $endorsed_to = '';

    public string $result_remarks = '';

    public string $reason = '';

    public string $pending_remarks = '';

    public ?int $assignee_id = null;

    public function mount(Ticket $ticket): void
    {
        $this->authorize('view', $ticket);
        $this->ticketId = $ticket->id;
    }

    #[Computed]
    public function ticket(): Ticket
    {
        return Ticket::with([
            'category.parent', 'priority', 'requester', 'assignee', 'resolvedBy', 'closedBy', 'canceledBy', 'loggedBy',
            'messages.author', 'statusHistories.changedBy',
        ])->findOrFail($this->ticketId);
    }

    #[Computed]
    public function canSeeNotes(): bool
    {
        return Auth::user()->can('viewInternalNotes', $this->ticket);
    }

    #[Computed]
    public function notes()
    {
        // Loaded only after the policy check; never part of the base query.
        return $this->canSeeNotes ? $this->ticket->internalNotes()->with('author')->get() : collect();
    }

    #[Computed]
    public function staff()
    {
        return User::active()->misStaff()->orderBy('name')->get(['id', 'name']);
    }

    private function act(string $ability, callable $fn, ?string $success = null): void
    {
        $ticket = Ticket::findOrFail($this->ticketId);
        $this->authorize($ability, $ticket);

        $fn(app(TicketWorkflow::class), $ticket, Auth::user());

        unset($this->ticket, $this->notes);
        if ($success) {
            Flux::toast(variant: 'success', text: $success);
        }
    }

    public function claim(): void
    {
        $this->act('claim', fn ($w, $t, $u) => $w->claim($t, $u), __('You are now assisting this client.'));
    }

    public function startWork(): void
    {
        $this->act('updateStatus', fn ($w, $t, $u) => $w->changeStatus($t, TicketStatus::InProgress, $u), __('Marked as in progress.'));
    }

    public function markPending(): void
    {
        $this->validate(['pending_remarks' => ['required', 'string', 'max:2000']], [], ['pending_remarks' => __('request for information')]);
        $this->act('updateStatus', fn ($w, $t, $u) => $w->changeStatus($t, TicketStatus::PendingRequester, $u, $this->pending_remarks), __('Requester asked for more information.'));
        $this->reset('pending_remarks');
        Flux::modal('pending')->close();
    }

    public function assign(): void
    {
        $this->validate(['assignee_id' => ['required', 'integer']], [], ['assignee_id' => __('staff member')]);
        $this->act('assign', fn ($w, $t, $u) => $w->assign($t, User::findOrFail($this->assignee_id), $u), __('Transaction assigned.'));
        $this->reset('assignee_id');
        Flux::modal('assign')->close();
    }

    public function saveResult(): void
    {
        $this->validate(['result' => ['required', Rule::enum(TicketResult::class)]], [], ['result' => __('result')]);
        $this->act('recordResult', fn ($w, $t, $u) => $w->recordResult($t, TicketResult::from($this->result), $u, $this->result_remarks ?: null, $this->endorsed_to ?: null), __('Result recorded.'));
        $this->reset('result', 'endorsed_to', 'result_remarks');
        Flux::modal('result')->close();
    }

    public function closeTicket(): void
    {
        $this->act('close', fn ($w, $t, $u) => $w->close($t, $u), __('Transaction closed.'));
    }

    public function cancelTicket(): void
    {
        $this->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->act('cancel', fn ($w, $t, $u) => $w->cancel($t, $u, $this->reason), __('Transaction canceled.'));
        $this->reset('reason');
        Flux::modal('cancel')->close();
    }

    public function reopen(): void
    {
        $this->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->act('reopen', fn ($w, $t, $u) => $w->reopen($t, $u, $this->reason), __('Transaction reopened and returned to MIS.'));
        $this->reset('reason');
        Flux::modal('reopen')->close();
    }

    public function acknowledge(): void
    {
        $this->act('acknowledge', fn ($w, $t, $u) => $w->acknowledge($t, $u), __('Thank you! Transaction marked as completed.'));
    }

    public function sendMessage(): void
    {
        $this->validate(['message' => ['required', 'string', 'max:5000']]);
        $this->act('reply', fn ($w, $t, $u) => $w->addMessage($t, $u, $this->message));
        $this->reset('message');
    }

    public function addNote(): void
    {
        $this->validate(['note' => ['required', 'string', 'max:5000']]);
        $this->act('addInternalNote', fn ($w, $t, $u) => $w->addInternalNote($t, $u, $this->note), __('Internal note added.'));
        $this->reset('note');
    }

    public function render()
    {
        return $this->view()->title($this->ticket->ticket_number);
    }
}; ?>

@php($t = $this->ticket)
@php($me = auth()->user())
<section class="w-full space-y-6">
    {{-- Header --}}
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <flux:button variant="ghost" size="sm" icon="arrow-left" class="-ms-2"
                :href="$t->requester_id === $me->id && ! $me->isMis() ? route('tickets.mine') : route('tickets.index')" wire:navigate>
                {{ $t->requester_id === $me->id && ! $me->isMis() ? __('My requests') : __('Transactions') }}
            </flux:button>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <flux:heading size="xl" level="1" class="font-mono">{{ $t->ticket_number }}</flux:heading>
                <flux:badge :color="$t->status->color()">{{ $t->status->label() }}</flux:badge>
                @if ($t->priority)
                    <flux:badge size="sm" :color="$t->priority->color" variant="outline">{{ $t->priority->name }}</flux:badge>
                @endif
                @if ($t->result)
                    <flux:badge size="sm" color="zinc">{{ $t->result->shortLabel() }}</flux:badge>
                @endif
            </div>
            <flux:subheading class="mt-1">{{ $t->subject }}</flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            @can('claim', $t)
                <flux:button variant="primary" icon="hand-raised" wire:click="claim" data-test="claim">{{ __('Claim / Assist') }}</flux:button>
            @endcan
            @can('updateStatus', $t)
                @if (in_array($t->status, [TicketStatus::Accepted, TicketStatus::PendingRequester, TicketStatus::Reopened], true))
                    <flux:button icon="play" wire:click="startWork">{{ __('Start work') }}</flux:button>
                @endif
                @if ($t->status !== TicketStatus::PendingRequester && $t->requester_id)
                    <flux:modal.trigger name="pending"><flux:button icon="chat-bubble-left-ellipsis">{{ __('Ask requester') }}</flux:button></flux:modal.trigger>
                @endif
            @endcan
            @can('recordResult', $t)
                <flux:modal.trigger name="result"><flux:button variant="primary" icon="clipboard-document-check" data-test="record-result">{{ __('Record result') }}</flux:button></flux:modal.trigger>
            @endcan
            @can('acknowledge', $t)
                <flux:button variant="primary" icon="check-badge" wire:click="acknowledge"
                    wire:confirm="{{ __('Confirm that this transaction has been completed?') }}" data-test="acknowledge">{{ __('Confirm completed') }}</flux:button>
            @endcan
            @can('reopen', $t)
                <flux:modal.trigger name="reopen"><flux:button icon="arrow-path">{{ __('Not resolved — reopen') }}</flux:button></flux:modal.trigger>
            @endcan
            @can('close', $t)
                <flux:button icon="lock-closed" wire:click="closeTicket" wire:confirm="{{ __('Close this transaction?') }}">{{ __('Close') }}</flux:button>
            @endcan

            <flux:dropdown align="end">
                <flux:button icon="ellipsis-horizontal" :aria-label="__('More actions')" />
                <flux:menu>
                    @can('print', $t)
                        <flux:menu.item icon="printer" :href="route('tickets.print', $t)" target="_blank">{{ __('Print Transactions Form') }}</flux:menu.item>
                    @endcan
                    @can('assign', $t)
                        <flux:modal.trigger name="assign"><flux:menu.item icon="user-plus">{{ $t->assigned_to_id ? __('Transfer') : __('Assign') }}</flux:menu.item></flux:modal.trigger>
                    @endcan
                    @can('cancel', $t)
                        <flux:modal.trigger name="cancel"><flux:menu.item icon="x-circle" variant="danger">{{ __('Cancel transaction') }}</flux:menu.item></flux:modal.trigger>
                    @endcan
                </flux:menu>
            </flux:dropdown>
        </div>
    </div>

    <flux:error name="ticket" />

    @if ($t->source === \App\Enums\TicketSource::Guest && $me->isMis() && $t->status->isOpen())
        <flux:callout icon="identification" color="amber">
            <flux:callout.heading>{{ __('Submitted without logging in — verify identity first') }}</flux:callout.heading>
            <flux:callout.text>
                {{ __('Before resetting any account, confirm the client is :name (:id): check their school ID in person, or call :phone and ask details only the account owner would know. Send new credentials only to a verified contact.', ['name' => $t->client_name, 'id' => $t->client_id_number, 'phone' => $t->client_contact_number]) }}
            </flux:callout.text>
        </flux:callout>
    @endif

    @if ($t->status === TicketStatus::Resolved && $t->requester_id === $me->id)
        <flux:callout icon="check-circle" color="green">
            <flux:callout.heading>{{ __('MIS marked this transaction as accomplished') }}</flux:callout.heading>
            <flux:callout.text>{{ __('Please confirm it is completed, or reopen it if the problem remains.') }}</flux:callout.text>
        </flux:callout>
    @elseif ($t->status === TicketStatus::PendingRequester && $t->requester_id === $me->id)
        <flux:callout icon="exclamation-circle" color="orange">
            <flux:callout.heading>{{ __('MIS needs more information from you') }}</flux:callout.heading>
            <flux:callout.text>{{ __('Reply in the conversation below so MIS can continue.') }}</flux:callout.text>
        </flux:callout>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Transaction --}}
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading size="lg">{{ __('Transaction') }}</flux:heading>
                <dl class="mt-4 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-zinc-500">{{ __('Transaction type') }}</dt><dd class="font-medium">{{ $t->category?->parent?->name }} → {{ $t->category?->name }}</dd></div>
                    <div><dt class="text-zinc-500">{{ __('Date / Time') }}</dt><dd class="font-medium">{{ $t->created_at->format('M. j, Y · g:i A') }}</dd></div>
                    @foreach ($t->category_details ?? [] as $d)
                        <div><dt class="text-zinc-500">{{ $d['label'] }}</dt><dd class="font-medium">{{ $d['value'] }}</dd></div>
                    @endforeach
                    @if ($t->location)
                        <div><dt class="text-zinc-500">{{ __('Location') }}</dt><dd class="font-medium">{{ $t->location }}</dd></div>
                    @endif
                </dl>
                @if ($t->description)
                    <div class="mt-4 whitespace-pre-line rounded-lg bg-zinc-50 p-3 text-sm dark:bg-zinc-800/60">{{ $t->description }}</div>
                @endif
            </div>

            {{-- Results --}}
            @if ($t->result || $t->resolution_summary)
                <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                    <flux:heading size="lg">{{ __('Results') }}</flux:heading>
                    <div class="mt-3 space-y-1 text-sm">
                        <div class="font-medium">{{ $t->result?->label() }} {{ $t->endorsed_to }}</div>
                        @if ($t->resolution_summary && $t->resolution_summary !== $t->result?->label())
                            <div class="whitespace-pre-line text-zinc-600 dark:text-zinc-300">{{ $t->resolution_summary }}</div>
                        @endif
                    </div>
                </div>
            @endif

            {{-- Conversation --}}
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading size="lg">{{ __('Conversation') }}</flux:heading>
                <div class="mt-4 space-y-4">
                    @forelse ($t->messages as $m)
                        @php($mine = $m->user_id === $me->id)
                        <div class="flex {{ $mine ? 'justify-end' : '' }}" wire:key="msg-{{ $m->id }}">
                            <div class="max-w-[85%] rounded-xl px-4 py-2.5 text-sm {{ $mine ? 'bg-blue-50 dark:bg-blue-950' : 'bg-zinc-100 dark:bg-zinc-800' }}">
                                <div class="mb-1 text-xs text-zinc-500">
                                    <span class="font-medium text-zinc-700 dark:text-zinc-200">{{ $m->author?->name ?? __('Deleted user') }}</span>
                                    @if ($m->author?->isMis()) <flux:badge size="sm" color="indigo" class="ms-1">MIS</flux:badge> @endif
                                    · {{ $m->created_at->diffForHumans() }}
                                </div>
                                <div class="whitespace-pre-line">{{ $m->body }}</div>
                            </div>
                        </div>
                    @empty
                        <flux:text>{{ __('No messages yet.') }}</flux:text>
                    @endforelse
                </div>
                @can('reply', $t)
                    <form wire:submit="sendMessage" class="mt-4 space-y-2">
                        <flux:textarea wire:model="message" rows="2" :placeholder="__('Write a message…')" :aria-label="__('Message')" />
                        <div class="flex justify-end"><flux:button type="submit" size="sm" variant="primary" icon="paper-airplane">{{ __('Send') }}</flux:button></div>
                    </form>
                @endcan
            </div>

            {{-- Internal notes (MIS only) --}}
            @if ($this->canSeeNotes)
                <div class="rounded-xl border border-amber-300 bg-amber-50/50 p-5 dark:border-amber-800 dark:bg-amber-950/20">
                    <flux:heading size="lg" class="flex items-center gap-2"><flux:icon.lock-closed variant="mini" /> {{ __('Internal notes') }}</flux:heading>
                    <flux:text class="text-xs">{{ __('Visible to MIS only. Never shown to the requester.') }}</flux:text>
                    <div class="mt-3 space-y-3">
                        @forelse ($this->notes as $n)
                            <div class="text-sm" wire:key="note-{{ $n->id }}">
                                <div class="text-xs text-zinc-500"><span class="font-medium">{{ $n->author?->name }}</span> · {{ $n->created_at->diffForHumans() }}</div>
                                <div class="whitespace-pre-line">{{ $n->body }}</div>
                            </div>
                        @empty
                            <flux:text>{{ __('No internal notes.') }}</flux:text>
                        @endforelse
                    </div>
                    <form wire:submit="addNote" class="mt-3 space-y-2">
                        <flux:textarea wire:model="note" rows="2" :placeholder="__('Add an internal note…')" :aria-label="__('Internal note')" />
                        <div class="flex justify-end"><flux:button type="submit" size="sm">{{ __('Add note') }}</flux:button></div>
                    </form>
                </div>
            @endif
        </div>

        {{-- Side panel --}}
        <div class="space-y-6">
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading>{{ __('Basic Profile') }}</flux:heading>
                <dl class="mt-3 space-y-2 text-sm">
                    <div><dt class="text-zinc-500">{{ __('Client') }}</dt><dd class="font-medium">{{ $t->client_name }}</dd></div>
                    <div class="flex gap-6">
                        <div><dt class="text-zinc-500">{{ __('Type') }}</dt><dd>{{ $t->client_type?->label() }}</dd></div>
                        <div><dt class="text-zinc-500">{{ __('Sex') }}</dt><dd>{{ $t->client_sex?->value ?? '—' }}</dd></div>
                    </div>
                    <div><dt class="text-zinc-500">{{ __('Student/Employee No.') }}</dt><dd>{{ $t->client_id_number ?? '—' }}</dd></div>
                    @if ($me->isMis() || $t->requester_id === $me->id)
                        <div><dt class="text-zinc-500">{{ __('Contact number') }}</dt><dd>{{ $t->client_contact_number ?? '—' }}</dd></div>
                        @if ($t->client_email)
                            <div><dt class="text-zinc-500">{{ __('Email') }}</dt><dd class="break-all">{{ $t->client_email }}</dd></div>
                        @endif
                    @endif
                    <div><dt class="text-zinc-500">{{ __('Source') }}</dt><dd>{{ $t->source->label() }}{{ $t->loggedBy ? ' · '.$t->loggedBy->name : '' }}</dd></div>
                </dl>
            </div>

            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading>{{ __('Handling') }}</flux:heading>
                <dl class="mt-3 space-y-2 text-sm">
                    <div><dt class="text-zinc-500">{{ __('Assisted by') }}</dt><dd>{{ $t->assignee?->name ?? __('Not yet assigned') }}@if ($t->accepted_at) <span class="text-zinc-500">· {{ $t->accepted_at->format('M j, g:i A') }}</span>@endif</dd></div>
                    <div><dt class="text-zinc-500">{{ __('Accomplished by') }}</dt><dd>{{ $t->resolvedBy?->name ?? '—' }}@if ($t->resolved_at) <span class="text-zinc-500">· {{ $t->resolved_at->format('M j, g:i A') }}</span>@endif</dd></div>
                    @if ($t->client_acknowledged_at)
                        <div><dt class="text-zinc-500">{{ __('Client confirmed') }}</dt><dd>{{ $t->client_acknowledged_at->format('M j, Y g:i A') }}</dd></div>
                    @endif
                    @if ($me->isMis() && $t->resolution_due_at && $t->status->isOpen())
                        <div><dt class="text-zinc-500">{{ __('Target resolution') }}</dt>
                            <dd class="{{ $t->resolution_due_at->isPast() ? 'font-medium text-red-600' : '' }}">{{ $t->resolution_due_at->format('M j, g:i A') }}{{ $t->resolution_due_at->isPast() ? ' · '.__('overdue') : '' }}</dd></div>
                    @endif
                </dl>
            </div>

            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading>{{ __('History') }}</flux:heading>
                <ol class="mt-3 space-y-3 border-s border-zinc-200 ps-4 text-sm dark:border-zinc-700">
                    @foreach ($t->statusHistories as $h)
                        <li wire:key="h-{{ $h->id }}">
                            <div class="font-medium">{{ $h->to_status->label() }}</div>
                            <div class="text-xs text-zinc-500">{{ $h->changedBy?->name ?? __('System') }} · {{ $h->created_at->format('M j, g:i A') }}</div>
                            @if ($h->remarks)<div class="text-xs text-zinc-600 dark:text-zinc-300">{{ $h->remarks }}</div>@endif
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>
    </div>

    {{-- Modals --}}
    <flux:modal name="result" class="w-full max-w-lg">
        <form wire:submit="saveResult" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('RESULTS') }}</flux:heading>
                <flux:text>{{ __('To be accomplished by MIS Staff.') }}</flux:text>
            </div>
            <flux:radio.group wire:model.live="result">
                @foreach (TicketResult::cases() as $r)
                    <flux:radio :value="$r->value" :label="$r->label()" />
                @endforeach
            </flux:radio.group>
            @if ($result === TicketResult::ForEndorsement->value)
                <flux:input wire:model="endorsed_to" :label="__('Endorsed to (office / person)')" required />
            @endif
            <flux:textarea wire:model="result_remarks" rows="3"
                :label="$result === TicketResult::Unaccomplished->value ? __('Please state reason(s)') : __('Remarks / resolution summary')"
                :required="$result === TicketResult::Unaccomplished->value" />
            <flux:error name="remarks" />
            <flux:error name="endorsed_to" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save result') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="pending" class="w-full max-w-lg">
        <form wire:submit="markPending" class="space-y-5">
            <flux:heading size="lg">{{ __('Ask the requester for information') }}</flux:heading>
            <flux:textarea wire:model="pending_remarks" rows="3" :label="__('What do you need?')" required />
            <flux:error name="remarks" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Send & mark pending') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="assign" class="w-full max-w-md">
        <form wire:submit="assign" class="space-y-5">
            <flux:heading size="lg">{{ __('Assign to MIS staff') }}</flux:heading>
            <flux:select wire:model="assignee_id" :label="__('Staff member')" required>
                <flux:select.option value="">{{ __('Select…') }}</flux:select.option>
                @foreach ($this->staff as $s)
                    <flux:select.option :value="$s->id">{{ $s->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:error name="assignee" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Assign') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="cancel" class="w-full max-w-md">
        <form wire:submit="cancelTicket" class="space-y-5">
            <flux:heading size="lg">{{ __('Cancel this transaction?') }}</flux:heading>
            <flux:textarea wire:model="reason" rows="2" :label="__('Reason')" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Keep it') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">{{ __('Cancel transaction') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="reopen" class="w-full max-w-md">
        <form wire:submit="reopen" class="space-y-5">
            <flux:heading size="lg">{{ __('Reopen this transaction') }}</flux:heading>
            <flux:textarea wire:model="reason" rows="3" :label="__('What is still wrong?')" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Reopen') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
