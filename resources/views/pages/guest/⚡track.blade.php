<?php

use App\Models\Ticket;
use App\Services\TicketWorkflow;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Public status check for guest requests: transaction number + tracking code. */
new #[Layout('layouts::guest'), Title('Track your request')] class extends Component {
    #[Url(except: '')]
    public string $number = '';

    public string $code = '';

    #[Locked]
    public ?int $ticketId = null;

    public function lookup(): void
    {
        $this->validate([
            'number' => ['required', 'string', 'max:30'],
            'code' => ['required', 'string', 'max:20'],
        ], [], ['number' => __('transaction number'), 'code' => __('tracking code')]);

        $key = 'guest-track:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages(['code' => __('Too many attempts. Please wait a minute and try again.')]);
        }
        RateLimiter::hit($key, 60);

        $ticket = TicketWorkflow::findForTracking($this->number, $this->code);

        if (! $ticket) {
            $this->ticketId = null;
            // Same message whether the number or the code is wrong.
            throw ValidationException::withMessages(['code' => __('No request matches that transaction number and tracking code.')]);
        }

        $this->ticketId = $ticket->id;
    }

    #[Computed]
    public function ticket(): ?Ticket
    {
        // Only fields safe for the guest are shown; internal notes are never loaded.
        return $this->ticketId
            ? Ticket::with(['category', 'statusHistories', 'messages' => fn ($q) => $q->with('author')])->find($this->ticketId)
            : null;
    }
}; ?>

<div class="space-y-6">
    <div class="text-center">
        <flux:heading size="xl" level="1">{{ __('Track your request') }}</flux:heading>
        <flux:subheading>{{ __('Enter the transaction number and tracking code you received.') }}</flux:subheading>
    </div>

    <form wire:submit="lookup" class="grid gap-4 rounded-xl border border-zinc-200 bg-white p-5 sm:grid-cols-[1fr_1fr_auto] sm:items-end dark:border-zinc-700 dark:bg-zinc-900">
        <flux:input wire:model="number" :label="__('Transaction No.')" placeholder="MIS-{{ now()->year }}-00001" required />
        <flux:input wire:model="code" :label="__('Tracking code')" class="font-mono uppercase" autocomplete="off" required />
        <flux:button type="submit" variant="primary">{{ __('Check status') }}</flux:button>
        <div class="sm:col-span-3"><flux:error name="code" /></div>
    </form>

    @if ($t = $this->ticket)
        <div class="space-y-5 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="font-mono text-lg font-semibold">{{ $t->ticket_number }}</div>
                    <flux:text>{{ $t->category?->name }} · {{ __('submitted') }} {{ $t->created_at->format('M j, Y g:i A') }}</flux:text>
                </div>
                <flux:badge size="lg" :color="$t->status->color()" data-test="guest-status">{{ $t->status->loginSheetLabel() }}</flux:badge>
            </div>

            @if ($t->result)
                <flux:callout :icon="$t->status->isOpen() ? 'clock' : 'check-circle'" :color="$t->status->isOpen() ? 'amber' : 'green'">
                    <flux:callout.heading>{{ $t->result->label() }} {{ $t->endorsed_to }}</flux:callout.heading>
                    @if ($t->resolution_summary && $t->resolution_summary !== $t->result->label())
                        <flux:callout.text>{{ $t->resolution_summary }}</flux:callout.text>
                    @endif
                </flux:callout>
            @endif

            @if ($t->messages->isNotEmpty())
                <div class="space-y-3">
                    <flux:heading>{{ __('Messages from MIS') }}</flux:heading>
                    @foreach ($t->messages as $m)
                        <div class="rounded-lg bg-zinc-100 px-4 py-2.5 text-sm dark:bg-zinc-800">
                            <div class="mb-1 text-xs text-zinc-500">{{ __('MIS Office') }} · {{ $m->created_at->diffForHumans() }}</div>
                            <div class="whitespace-pre-line">{{ $m->body }}</div>
                        </div>
                    @endforeach
                </div>
            @endif

            <div>
                <flux:heading>{{ __('History') }}</flux:heading>
                <ol class="mt-2 space-y-2 border-s border-zinc-200 ps-4 text-sm dark:border-zinc-700">
                    @foreach ($t->statusHistories as $h)
                        <li><span class="font-medium">{{ $h->to_status->label() }}</span> <span class="text-zinc-500">· {{ $h->created_at->format('M j, g:i A') }}</span></li>
                    @endforeach
                </ol>
            </div>

            <flux:text class="text-xs">{{ __('MIS may call your contact number to verify your identity. Questions? Visit the MIS office and mention your transaction number.') }}</flux:text>
        </div>
    @endif

    <p class="text-center text-sm">
        <flux:link :href="route('guest.account-help')" wire:navigate>{{ __('Send a new request') }}</flux:link>
        <span class="text-zinc-400">·</span>
        <flux:link :href="route('login')" wire:navigate>{{ __('Log in') }}</flux:link>
    </p>
</div>
