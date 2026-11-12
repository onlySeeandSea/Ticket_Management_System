<?php

use App\Concerns\ProfileValidationRules;
use App\Enums\UserType;
use App\Models\Department;
use App\Services\AuditLogger;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Profile settings')] class extends Component {
    use ProfileValidationRules;

    public string $name = '';
    public string $email = '';

    public string $user_type = '';

    public string $sex = '';

    public ?int $department_id = null;

    public string $id_number = '';

    public string $phone = '';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $user = Auth::user();

        $this->name = $user->name;
        $this->email = $user->email;
        $this->user_type = $user->user_type?->value ?? '';
        $this->sex = $user->sex?->value ?? '';
        $this->department_id = $user->department_id;
        $this->id_number = $user->id_number ?? '';
        $this->phone = $user->phone ?? '';
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        if (config('fortify.lowercase_usernames')) {
            $this->email = Str::lower($this->email);
        }

        $validated = $this->validate([
            ...$this->profileRules($user->id),
            // Visitor accounts (created by MIS) keep their type; others choose from self-service types.
            ...$this->institutionalRules($user->id, selfService: $user->user_type !== UserType::Visitor),
        ]);

        $validated['id_number'] = $validated['id_number'] ?: null;
        $validated['phone'] = $validated['phone'] ?: null;

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        app(AuditLogger::class)->logChanges('user.profile_updated', $user);

        Flux::toast(variant: 'success', text: __('Profile updated.'));
    }

    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }

    #[Computed]
    public function departments()
    {
        return Department::active()
            ->orWhere('id', Auth::user()->department_id)
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && ! Auth::user()->hasVerifiedEmail();
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Profile settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Profile')" :subheading="__('Update your name and email address')">
        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
            <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="name" />

            <div>
                <flux:input wire:model="email" :label="__('Email')" type="email" required autocomplete="email" />

                @if ($this->hasUnverifiedEmail)
                    <div>
                        <flux:text class="mt-4">
                            {{ __('Your email address is unverified.') }}

                            <flux:link class="text-sm cursor-pointer" wire:click.prevent="resendVerificationNotification">
                                {{ __('Click here to re-send the verification email.') }}
                            </flux:link>
                        </flux:text>

                        @if (session('status') === 'verification-link-sent')
                            <flux:text class="mt-2 font-medium !dark:text-green-400 !text-green-600">
                                {{ __('A new verification link has been sent to your email address.') }}
                            </flux:text>
                        @endif
                    </div>
                @endif
            </div>

            <div class="grid gap-6 sm:grid-cols-2">
                <flux:select wire:model="user_type" :label="__('Account type')" required>
                    <flux:select.option value="">{{ __('Select…') }}</flux:select.option>
                    @foreach (UserType::cases() as $type)
                        @if (in_array($type, UserType::selfRegisterable(), true) || $user_type === $type->value)
                            <flux:select.option :value="$type->value">{{ $type->label() }}</flux:select.option>
                        @endif
                    @endforeach
                </flux:select>
                <flux:select wire:model="sex" :label="__('Sex')" required>
                    <flux:select.option value="">{{ __('Select…') }}</flux:select.option>
                    @foreach (\App\Enums\Sex::cases() as $s)
                        <flux:select.option :value="$s->value">{{ $s->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            @if ($this->departments->isNotEmpty())
                <flux:select wire:model="department_id" :label="__('Department / Office')">
                    <flux:select.option value="">{{ __('Select your department…') }}</flux:select.option>
                    @foreach ($this->departments as $department)
                        <flux:select.option :value="$department->id">{{ $department->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <div class="grid gap-6 sm:grid-cols-2">
                <flux:input wire:model="id_number" :label="__('Student / Employee ID')" type="text" autocomplete="off" />
                <flux:input wire:model="phone" :label="__('Contact number')" type="tel" autocomplete="tel" />
            </div>

            <div class="flex items-center gap-4">
                <div class="flex items-center justify-end">
                    <flux:button variant="primary" type="submit" class="w-full" data-test="update-profile-button">
                        {{ __('Save') }}
                    </flux:button>
                </div>

            </div>
        </form>

        {{-- Self-service account deletion is intentionally not offered: tickets and audit
             records reference the account. Closure / erasure requests go through MIS. --}}
        <flux:callout icon="information-circle" class="mt-10">
            <flux:callout.text>
                {{ __('To close your account or request removal of your personal data, please contact the MIS office.') }}
            </flux:callout.text>
        </flux:callout>
    </x-pages::settings.layout>
</section>
