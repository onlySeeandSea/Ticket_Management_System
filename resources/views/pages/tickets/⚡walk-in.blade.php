<?php

use App\Enums\Permission;
use App\Enums\Sex;
use App\Enums\TicketResult;
use App\Enums\UserType;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\TicketWorkflow;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * MIS staff encodes a walk-in client's Transactions Form (FM-TM-MIS-03),
 * optionally recording the RESULTS section right away.
 */
new #[Title('Log walk-in transaction')] class extends Component {
    // Basic Profile
    public string $client_type = 'student';

    public string $client_id_number = '';

    public string $client_first_name = '';

    public string $client_middle_initial = '';

    public string $client_last_name = '';

    public string $client_sex = '';

    public string $client_contact_number = '';

    /** Linked account found by lookup (optional). */
    #[Locked]
    public ?int $requester_id = null;

    public string $lookup = '';

    // Transaction
    public ?int $category_id = null;

    public array $details = [];

    public string $description = '';

    // RESULTS (optional at encoding time)
    public string $result = '';

    public string $endorsed_to = '';

    public string $result_remarks = '';

    public bool $assist_now = true;

    public function mount(): void
    {
        $this->authorize(Permission::TicketsClaim->value);
    }

    public function updatedCategoryId(): void
    {
        $this->details = [];
        $this->resetValidation('details');
        unset($this->category);
    }

    /** Find an existing account by email or Student/Employee No. to prefill the profile. */
    public function findAccount(): void
    {
        $this->authorize(Permission::TicketsClaim->value);
        $term = trim($this->lookup);

        if ($term === '') {
            return;
        }

        $user = User::active()
            ->where(fn ($q) => $q->where('email', mb_strtolower($term))->orWhere('id_number', $term))
            ->first();

        if (! $user) {
            Flux::toast(variant: 'warning', text: __('No active account matches “:term”. You can still log the client manually.', ['term' => $term]));

            return;
        }

        $name = TicketWorkflow::guessName($user->name);
        $this->requester_id = $user->id;
        $this->client_type = $user->user_type?->value ?? 'student';
        $this->client_id_number = $user->id_number ?? '';
        $this->client_first_name = $name['first_name'];
        $this->client_middle_initial = $name['middle_initial'] ?? '';
        $this->client_last_name = $name['last_name'];
        $this->client_sex = $user->sex?->value ?? '';
        $this->client_contact_number = $user->phone ?? '';

        Flux::toast(text: __('Linked to :name’s account. They will see this transaction online.', ['name' => $user->name]));
    }

    public function unlinkAccount(): void
    {
        $this->requester_id = null;
    }

    #[Computed]
    public function linkedUser(): ?User
    {
        return $this->requester_id ? User::find($this->requester_id) : null;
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

    public function save(bool $another = false): void
    {
        $this->authorize(Permission::TicketsClaim->value);
        $workflow = app(TicketWorkflow::class);

        $this->validate([
            'client_type' => ['required', Rule::enum(UserType::class)],
            'client_id_number' => ['nullable', 'string', 'max:50'],
            'client_first_name' => ['required', 'string', 'max:100'],
            'client_middle_initial' => ['nullable', 'string', 'max:5'],
            'client_last_name' => ['required', 'string', 'max:100'],
            'client_sex' => ['required', Rule::enum(Sex::class)],
            'client_contact_number' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
            'category_id' => ['required', 'integer'],
            'description' => ['nullable', 'string', 'max:5000'],
            'result' => ['nullable', Rule::enum(TicketResult::class)],
        ], [], [
            'category_id' => __('transaction type'),
            'client_sex' => __('sex'),
        ]);

        $staff = Auth::user();
        $result = $this->result !== '' ? TicketResult::from($this->result) : null;

        // One transaction: if recording the result fails validation, nothing is logged.
        $ticket = DB::transaction(function () use ($workflow, $staff, $result) {
            $ticket = $workflow->logWalkIn($staff, [
                'client_type' => $this->client_type,
                'client_id_number' => $this->client_id_number,
                'client_last_name' => $this->client_last_name,
                'client_first_name' => $this->client_first_name,
                'client_middle_initial' => $this->client_middle_initial,
                'client_sex' => $this->client_sex,
                'client_contact_number' => $this->client_contact_number,
                'requester_id' => $this->requester_id,
            ], [
                'category_id' => $this->category_id,
                'details' => $this->details,
                'description' => $this->description,
            ], assistNow: $this->assist_now || $result !== null);

            if ($result) {
                $ticket = $workflow->recordResult($ticket, $result, $staff, $this->result_remarks ?: null, $this->endorsed_to ?: null);
            }

            return $ticket;
        });

        Flux::toast(variant: 'success', heading: __('Transaction logged'), text: __('Transaction No. :number', ['number' => $ticket->ticket_number]));

        if ($another) {
            $this->reset();
            $this->resetValidation();

            return;
        }

        $this->redirectRoute('tickets.show', $ticket, navigate: true);
    }
}; ?>

<section class="mx-auto w-full max-w-5xl space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Log walk-in transaction') }}</flux:heading>
        <flux:subheading>{{ __('Encode a client served at the MIS office. It is added to the Clients’ Login Sheet automatically.') }}</flux:subheading>
    </div>

    <form wire:submit="save" class="space-y-6 rounded-xl border border-zinc-200 bg-white p-4 sm:p-6 dark:border-zinc-700 dark:bg-zinc-900">
        <x-ticket.form-header />

        <div class="flex flex-wrap justify-between gap-2 text-sm text-zinc-600 dark:text-zinc-300">
            <span><span class="font-semibold">{{ __('Date:') }}</span> {{ now()->format('M. j, Y') }}</span>
            <span><span class="font-semibold">{{ __('Time:') }}</span> {{ now()->format('g:i A') }}</span>
        </div>

        {{-- Optional account lookup --}}
        <div class="rounded-lg bg-zinc-50 p-3 dark:bg-zinc-800/50">
            @if ($this->linkedUser)
                <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                    <span><flux:icon.link variant="micro" class="inline" /> {{ __('Linked account:') }} <strong>{{ $this->linkedUser->name }}</strong> · {{ $this->linkedUser->email }}</span>
                    <flux:button size="xs" variant="ghost" wire:click="unlinkAccount">{{ __('Unlink') }}</flux:button>
                </div>
            @else
                <div class="flex flex-wrap items-end gap-2">
                    <div class="min-w-56 flex-1">
                        <flux:input wire:model="lookup" wire:keydown.enter.prevent="findAccount" size="sm" icon="magnifying-glass"
                            :label="__('Client has an account? Find by email or Student/Employee No.')" />
                    </div>
                    <flux:button size="sm" wire:click="findAccount">{{ __('Find') }}</flux:button>
                </div>
            @endif
        </div>

        {{-- Basic Profile --}}
        <fieldset class="space-y-4">
            <legend class="text-sm font-semibold italic text-zinc-800 dark:text-zinc-100">{{ __('Basic Profile:') }}</legend>
            <flux:radio.group wire:model="client_type" variant="segmented" size="sm" :label="__('Client type')">
                @foreach (UserType::cases() as $type)
                    <flux:radio :value="$type->value" :label="$type->label()" />
                @endforeach
            </flux:radio.group>
            <div class="grid gap-4 sm:grid-cols-[1fr_6rem_1fr]">
                <flux:input wire:model="client_first_name" :label="__('First Name')" required />
                <flux:input wire:model="client_middle_initial" :label="__('M.I.')" maxlength="5" />
                <flux:input wire:model="client_last_name" :label="__('Last Name')" required />
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="client_id_number" :label="__('Student/Employee No.')" placeholder="26-LN-0000" />
                <flux:radio.group wire:model="client_sex" :label="__('Sex')" variant="segmented" size="sm">
                    @foreach (Sex::cases() as $sex)
                        <flux:radio :value="$sex->value" :label="$sex->value" />
                    @endforeach
                </flux:radio.group>
                <flux:input wire:model="client_contact_number" :label="__('Contact number')" type="tel" placeholder="09XXXXXXXXX" />
            </div>
        </fieldset>

        <flux:separator />

        <x-ticket.type-picker :groups="$this->groups" />

        @if ($this->category)
            <div class="space-y-4 rounded-lg bg-zinc-50 p-4 dark:bg-zinc-800/50">
                <flux:heading>{{ $this->category->parent?->name }} → {{ $this->category->name }}</flux:heading>
                <x-ticket.category-fields :category="$this->category" />
                <flux:textarea wire:model="description" :label="__('Details / remarks')" rows="3" />
            </div>
        @endif

        <flux:separator />

        {{-- RESULTS --}}
        <fieldset class="space-y-3">
            <legend class="text-sm font-semibold text-zinc-800 dark:text-zinc-100">
                {{ __('RESULTS:') }} <span class="font-normal italic text-zinc-500">{{ __('(To be accomplished by MIS Staff — leave blank if not yet done)') }}</span>
            </legend>
            <flux:radio.group wire:model.live="result">
                <flux:radio value="" :label="__('Not yet — keep the transaction open')" />
                @foreach (TicketResult::cases() as $r)
                    <flux:radio :value="$r->value" :label="$r->label()" />
                @endforeach
            </flux:radio.group>
            @if ($result === TicketResult::ForEndorsement->value)
                <flux:input wire:model="endorsed_to" :label="__('Endorsed to (office / person)')" required />
            @endif
            @if ($result !== '')
                <flux:textarea wire:model="result_remarks" rows="2"
                    :label="$result === TicketResult::Unaccomplished->value ? __('Please state reason(s)') : __('Remarks')"
                    :required="$result === TicketResult::Unaccomplished->value" />
            @else
                <flux:checkbox wire:model="assist_now" :label="__('I am assisting this client now (sets me as “Assisted by”)')" />
            @endif
            <flux:error name="remarks" />
            <flux:error name="endorsed_to" />
        </fieldset>

        <div class="flex flex-wrap justify-end gap-3">
            <flux:button variant="ghost" :href="route('tickets.index')" wire:navigate>{{ __('Cancel') }}</flux:button>
            <flux:button wire:click="save(true)" data-test="save-and-new">{{ __('Save & log another') }}</flux:button>
            <flux:button type="submit" variant="primary" data-test="save-walk-in">{{ __('Save transaction') }}</flux:button>
        </div>
    </form>
</section>
