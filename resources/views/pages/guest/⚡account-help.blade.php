<?php

use App\Enums\Sex;
use App\Enums\UserType;
use App\Services\TicketWorkflow;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Public account-recovery request for people who cannot log in
 * (most often: students who forgot their portal password).
 */
new #[Layout('layouts::guest'), Title('Can’t access your account?')] class extends Component {
    public string $account = 'portal';

    public string $client_type = 'student';

    public string $client_id_number = '';

    public string $client_first_name = '';

    public string $client_middle_initial = '';

    public string $client_last_name = '';

    public string $client_sex = '';

    public string $client_contact_number = '';

    public string $client_email = '';

    public string $description = '';

    public bool $consent = false;

    /** Honeypot: real users never see or fill this. */
    public string $website = '';

    #[Locked]
    public int $startedAt = 0;

    // Shown once after submitting.
    #[Locked]
    public ?string $submittedNumber = null;

    #[Locked]
    public ?string $trackingCode = null;

    public function mount(): void
    {
        $this->startedAt = now()->getTimestamp();
    }

    public function submit(TicketWorkflow $workflow): void
    {
        // Silently drop obvious bots (honeypot filled, or submitted within 3 seconds).
        if ($this->website !== '' || now()->getTimestamp() - $this->startedAt < 3) {
            $this->submittedNumber = 'MIS-'.now()->year.'-'.str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT);
            $this->trackingCode = Str::upper(Str::random(8));

            return;
        }

        $this->validate(['consent' => ['accepted']], ['consent.accepted' => __('Please agree so MIS can process your request.')]);

        $ipKey = 'guest-ticket:ip:'.request()->ip();
        $idKey = 'guest-ticket:id:'.Str::upper(trim($this->client_id_number));

        foreach ([[$ipKey, 5, 3600], [$idKey, 3, 86400]] as [$key, $max, $decay]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages([
                    'client_id_number' => __('Too many requests. Please try again later, or visit the MIS office.'),
                ]);
            }
        }

        [$ticket, $code] = $workflow->submitGuest($this->only([
            'account', 'client_type', 'client_id_number', 'client_first_name', 'client_middle_initial',
            'client_last_name', 'client_sex', 'client_contact_number', 'client_email', 'description',
        ]));

        RateLimiter::hit($ipKey, 3600);
        RateLimiter::hit($idKey, 86400);

        $this->submittedNumber = $ticket->ticket_number;
        $this->trackingCode = $code;
    }
}; ?>

<div class="space-y-6">
    @if ($submittedNumber)
        <div class="space-y-5 rounded-xl border border-green-300 bg-white p-6 text-center dark:border-green-800 dark:bg-zinc-900">
            <flux:icon.check-circle class="mx-auto size-12 text-green-600" />
            <flux:heading size="xl">{{ __('Request received') }}</flux:heading>
            <flux:text>{{ __('Save these details — you need both to check your request. The tracking code is shown only once.') }}</flux:text>
            <div class="mx-auto grid max-w-sm gap-3 text-start sm:grid-cols-2">
                <div class="rounded-lg bg-zinc-100 p-3 dark:bg-zinc-800">
                    <div class="text-xs text-zinc-500">{{ __('Transaction No.') }}</div>
                    <div class="font-mono text-lg font-semibold" data-test="guest-number">{{ $submittedNumber }}</div>
                </div>
                <div class="rounded-lg bg-zinc-100 p-3 dark:bg-zinc-800">
                    <div class="text-xs text-zinc-500">{{ __('Tracking code') }}</div>
                    <div class="font-mono text-lg font-semibold tracking-widest" data-test="guest-code">{{ $trackingCode }}</div>
                </div>
            </div>
            <flux:callout icon="identification" color="blue" class="text-start">
                <flux:callout.text>
                    {{ __('For your security, MIS will verify your identity before resetting any account — they may call your contact number, or ask you to show your school ID at the MIS office. MIS will never ask for your old password.') }}
                </flux:callout.text>
            </flux:callout>
            <div class="flex flex-wrap justify-center gap-3">
                <flux:button variant="primary" :href="route('guest.track', ['number' => $submittedNumber])" wire:navigate>{{ __('Track this request') }}</flux:button>
                <flux:button variant="ghost" :href="route('login')" wire:navigate>{{ __('Back to log in') }}</flux:button>
            </div>
        </div>
    @else
        <div class="text-center">
            <flux:heading size="xl" level="1">{{ __('Can’t access your account?') }}</flux:heading>
            <flux:subheading>{{ __('Forgot your portal password or locked out? Send a request to the MIS office — no login needed.') }}</flux:subheading>
        </div>

        <form wire:submit="submit" class="space-y-6 rounded-xl border border-zinc-200 bg-white p-5 sm:p-6 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:radio.group wire:model="account" :label="__('Which account can’t you access?')">
                @foreach (\App\Services\TicketWorkflow::GUEST_ACCOUNT_TYPES as $key => $option)
                    <flux:radio :value="$key" :label="__($option['label'])" />
                @endforeach
            </flux:radio.group>

            <flux:separator />

            <fieldset class="space-y-4">
                <legend class="text-sm font-semibold italic text-zinc-800 dark:text-zinc-100">{{ __('Basic Profile:') }}</legend>
                <flux:radio.group wire:model="client_type" variant="segmented" size="sm" :label="__('I am a')">
                    @foreach (UserType::selfRegisterable() as $type)
                        <flux:radio :value="$type->value" :label="$type->label()" />
                    @endforeach
                </flux:radio.group>
                <div class="grid gap-4 sm:grid-cols-[1fr_5rem_1fr]">
                    <flux:input wire:model="client_first_name" :label="__('First Name')" required autocomplete="given-name" />
                    <flux:input wire:model="client_middle_initial" :label="__('M.I.')" maxlength="5" />
                    <flux:input wire:model="client_last_name" :label="__('Last Name')" required autocomplete="family-name" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="client_id_number" :label="__('Student/Employee No.')" placeholder="26-LN-0000" required />
                    <flux:radio.group wire:model="client_sex" :label="__('Sex')" variant="segmented" size="sm">
                        @foreach (Sex::cases() as $sex)
                            <flux:radio :value="$sex->value" :label="$sex->label()" />
                        @endforeach
                    </flux:radio.group>
                    <flux:input wire:model="client_contact_number" :label="__('Contact number')" type="tel" placeholder="09XXXXXXXXX" required autocomplete="tel"
                        :description="__('MIS will use this to verify you and send updates.')" />
                    <flux:input wire:model="client_email" :label="__('Personal email (optional)')" type="email" autocomplete="email"
                        :description="__('Where you can receive your new login details.')" />
                </div>
            </fieldset>

            <flux:textarea wire:model="description" rows="3" :label="__('Anything else MIS should know? (optional)')"
                :placeholder="__('e.g. error message you see. Never type a password here.')" />

            {{-- Honeypot (hidden from people, visible to bots) --}}
            <div class="hidden" aria-hidden="true">
                <label>Website <input type="text" wire:model="website" tabindex="-1" autocomplete="off"></label>
            </div>

            <flux:checkbox wire:model="consent"
                :label="__('I confirm this information is mine and true, and I allow the MIS office to use it to verify my identity and process this request (Data Privacy Act of 2012).')" />
            <flux:error name="consent" />

            <div class="flex flex-wrap items-center justify-between gap-3">
                <flux:link :href="route('guest.track')" wire:navigate class="text-sm">{{ __('Already sent one? Track your request') }}</flux:link>
                <flux:button type="submit" variant="primary" data-test="submit-guest">{{ __('Send request') }}</flux:button>
            </div>
        </form>

        <p class="text-center text-sm text-zinc-500">
            {{ __('Forgot your password for this helpdesk site instead?') }}
            <flux:link :href="route('password.request')" wire:navigate>{{ __('Reset it here') }}</flux:link>
        </p>
    @endif
</div>
