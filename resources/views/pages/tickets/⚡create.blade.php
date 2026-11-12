<?php

use App\Enums\Permission;
use App\Models\TicketCategory;
use App\Models\TicketPriority;
use App\Services\TicketWorkflow;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Online request: the digital Transactions Form (FM-TM-MIS-03) for account holders.
 */
new #[Title('New request')] class extends Component {
    public ?int $category_id = null;

    /** @var array<string, mixed> dynamic category fields */
    public array $details = [];

    public string $client_last_name = '';

    public string $client_first_name = '';

    public string $client_middle_initial = '';

    public string $contact_number = '';

    public string $subject = '';

    public string $description = '';

    public string $location = '';

    public ?int $priority_id = null;

    public function mount(): void
    {
        $this->authorize(Permission::TicketsCreate->value);

        $user = Auth::user();
        $name = TicketWorkflow::guessName($user->name);
        $this->client_last_name = $name['last_name'];
        $this->client_first_name = $name['first_name'];
        $this->client_middle_initial = $name['middle_initial'] ?? '';
        $this->contact_number = $user->phone ?? '';
    }

    public function updatedCategoryId(): void
    {
        $this->details = [];
        $this->resetValidation();
        unset($this->category);
    }

    #[Computed]
    public function groups()
    {
        return TicketCategory::active()->whereNull('parent_id')->ordered()
            ->with(['children' => fn ($q) => $q->active()->ordered()])
            ->get()
            ->filter(fn ($g) => $g->children->isNotEmpty());
    }

    #[Computed]
    public function category(): ?TicketCategory
    {
        return $this->category_id
            ? TicketCategory::active()->with(['parent', 'fields' => fn ($q) => $q->where('is_active', true)])->find($this->category_id)
            : null;
    }

    #[Computed]
    public function priorities()
    {
        // Critical is reserved for MIS triage.
        return TicketPriority::active()->where('level', '<=', 3)->orderBy('level')->get();
    }

    #[Computed]
    public function profileIncomplete(): bool
    {
        return ! Auth::user()->user_type || ! Auth::user()->sex;
    }

    public function submit(TicketWorkflow $workflow): void
    {
        $this->authorize(Permission::TicketsCreate->value);

        if ($this->profileIncomplete) {
            $this->addError('profile', __('Please complete your profile (account type and sex) first.'));

            return;
        }

        $this->validate([
            'category_id' => ['required', 'integer'],
            'client_last_name' => ['required', 'string', 'max:100'],
            'client_first_name' => ['required', 'string', 'max:100'],
            'client_middle_initial' => ['nullable', 'string', 'max:5'],
            'contact_number' => ['required', 'string', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
            'subject' => ['nullable', 'string', 'max:200'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'location' => ['nullable', 'string', 'max:200'],
        ], [], [
            'category_id' => __('transaction type'),
            'client_last_name' => __('last name'),
            'client_first_name' => __('first name'),
        ]);

        $ticket = $workflow->submit(Auth::user(), [
            'category_id' => $this->category_id,
            'details' => $this->details,
            'client_last_name' => $this->client_last_name,
            'client_first_name' => $this->client_first_name,
            'client_middle_initial' => $this->client_middle_initial,
            'contact_number' => $this->contact_number,
            'subject' => $this->subject,
            'description' => $this->description,
            'location' => $this->location,
            'priority_id' => $this->priority_id,
        ]);

        Flux::toast(variant: 'success', heading: __('Request submitted'), text: __('Your transaction number is :number.', ['number' => $ticket->ticket_number]));
        $this->redirectRoute('tickets.show', $ticket, navigate: true);
    }
}; ?>

<section class="mx-auto w-full max-w-5xl space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('New request') }}</flux:heading>
        <flux:subheading>{{ __('Fill in the Transactions Form below. MIS will update you here and through your contact number.') }}</flux:subheading>
    </div>

    @if ($this->profileIncomplete)
        <flux:callout icon="exclamation-triangle" color="amber">
            <flux:callout.heading>{{ __('Complete your profile first') }}</flux:callout.heading>
            <flux:callout.text>{{ __('Your account type and sex are required for the MIS transaction records.') }}</flux:callout.text>
            <x-slot name="actions">
                <flux:button size="sm" :href="route('profile.edit')" wire:navigate>{{ __('Update profile') }}</flux:button>
            </x-slot>
        </flux:callout>
    @endif
    <flux:error name="profile" />

    <form wire:submit="submit" class="space-y-6 rounded-xl border border-zinc-200 bg-white p-4 sm:p-6 dark:border-zinc-700 dark:bg-zinc-900">
        <x-ticket.form-header />

        <div class="flex flex-wrap justify-between gap-2 text-sm text-zinc-600 dark:text-zinc-300">
            <span><span class="font-semibold">{{ __('Date:') }}</span> {{ now()->format('M. j, Y') }}</span>
            <span><span class="font-semibold">{{ __('Time:') }}</span> {{ now()->format('g:i A') }}</span>
        </div>

        {{-- Basic Profile --}}
        <fieldset class="space-y-4">
            <legend class="text-sm font-semibold italic text-zinc-800 dark:text-zinc-100">{{ __('Basic Profile:') }}</legend>
            <div class="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
                @foreach (\App\Enums\UserType::cases() as $type)
                    <span class="flex items-center gap-1.5 {{ auth()->user()->user_type === $type ? 'font-semibold text-zinc-900 dark:text-white' : 'text-zinc-400' }}">
                        <flux:icon :name="auth()->user()->user_type === $type ? 'check-circle' : 'stop'" variant="micro" />
                        {{ $type->label() }}
                    </span>
                @endforeach
                <span class="ms-auto text-zinc-600 dark:text-zinc-300">
                    <span class="font-semibold">{{ __('Student/Employee No.:') }}</span> {{ auth()->user()->id_number ?? '—' }}
                </span>
            </div>
            <div class="grid gap-4 sm:grid-cols-[1fr_6rem_1fr]">
                <flux:input wire:model="client_first_name" :label="__('First Name')" required />
                <flux:input wire:model="client_middle_initial" :label="__('M.I.')" maxlength="5" />
                <flux:input wire:model="client_last_name" :label="__('Last Name')" required />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="contact_number" :label="__('Contact number')" type="tel" required
                    :description="__('For updates on pending transactions.')" />
                <flux:input :label="__('Sex')" :value="auth()->user()->sex?->label() ?? '—'" readonly
                    :description="__('From your profile.')" />
            </div>
        </fieldset>

        <flux:separator />

        <x-ticket.type-picker :groups="$this->groups" />

        @if ($this->category)
            <div class="space-y-4 rounded-lg bg-zinc-50 p-4 dark:bg-zinc-800/50">
                <flux:heading>{{ $this->category->parent?->name }} → {{ $this->category->name }}</flux:heading>
                <x-ticket.category-fields :category="$this->category" />

                <flux:input wire:model="subject" :label="__('Short summary')" maxlength="200"
                    :placeholder="$this->category->name" :description="__('Optional. Defaults to the transaction type.')" />
                <flux:textarea wire:model="description" :label="__('Describe your concern')" rows="5" required
                    :placeholder="__('What happened, what you have tried, and any error message. Never include your password.')" />

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="location" :label="__('Location (building / room / office)')" :description="__('Needed if MIS has to go to you.')" />
                    <flux:select wire:model="priority_id" :label="__('Urgency')">
                        <flux:select.option value="">{{ __('Default for this transaction type') }}</flux:select.option>
                        @foreach ($this->priorities as $p)
                            <flux:select.option :value="$p->id">{{ $p->name }} — {{ $p->description }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
            </div>
        @endif

        <flux:callout icon="lock-closed" color="zinc" class="text-xs">
            <flux:callout.text>
                {{ __('MIS will never ask for your password or one-time codes. Your information is used only to process this transaction, in line with the Data Privacy Act of 2012.') }}
            </flux:callout.text>
        </flux:callout>

        <div class="flex justify-end gap-3">
            <flux:button variant="ghost" :href="route('tickets.mine')" wire:navigate>{{ __('Cancel') }}</flux:button>
            <flux:button type="submit" variant="primary" :disabled="$this->profileIncomplete" data-test="submit-request">
                {{ __('Submit request') }}
            </flux:button>
        </div>
    </form>
</section>
