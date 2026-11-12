<x-layouts::auth :title="__('Register')">
    <div class="flex flex-col gap-6">
        <x-auth-header :title="__('Create an account')" :description="__('Enter your details below to create your account')" />

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('register.store') }}" class="flex flex-col gap-6">
            @csrf
            <!-- Name -->
            <flux:input
                name="name"
                :label="__('Name')"
                :value="old('name')"
                type="text"
                required
                autofocus
                autocomplete="name"
                :placeholder="__('Full name')"
            />

            <!-- Email Address -->
            <flux:input
                name="email"
                :label="__('Email address')"
                :value="old('email')"
                type="email"
                required
                autocomplete="email"
                placeholder="{{ ($domains = config('helpdesk.allowed_email_domains')) ? 'name@'.$domains[0] : 'name@university.edu.ph' }}"
            />

            <!-- Account type -->
            <div class="grid grid-cols-2 gap-4">
                <flux:select name="user_type" :label="__('I am a')" required>
                    <flux:select.option value="" disabled :selected="! old('user_type')">{{ __('Select…') }}</flux:select.option>
                    @foreach (\App\Enums\UserType::selfRegisterable() as $type)
                        <flux:select.option :value="$type->value" :selected="old('user_type') === $type->value">{{ $type->label() }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select name="sex" :label="__('Sex')" required>
                    <flux:select.option value="" disabled :selected="! old('sex')">{{ __('Select…') }}</flux:select.option>
                    @foreach (\App\Enums\Sex::cases() as $sex)
                        <flux:select.option :value="$sex->value" :selected="old('sex') === $sex->value">{{ $sex->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <!-- Department / Office -->
            @if ($departments->isNotEmpty())
                <flux:select name="department_id" :label="__('Department / Office')" required>
                    <flux:select.option value="" disabled :selected="! old('department_id')">{{ __('Select your department…') }}</flux:select.option>
                    @foreach ($departments as $department)
                        <flux:select.option :value="$department->id" :selected="(string) old('department_id') === (string) $department->id">{{ $department->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <!-- Student / Employee number -->
            <flux:input
                name="id_number"
                :label="__('Student / Employee No.')"
                :value="old('id_number')"
                type="text"
                autocomplete="off"
                placeholder="26-LN-0000"
                :description:trailing="__('Optional. Helps MIS verify your identity.')"
            />

            <!-- Contact number (Clients' Login Sheet: for updates on pending transactions) -->
            <flux:input
                name="phone"
                :label="__('Contact number')"
                :value="old('phone')"
                type="tel"
                autocomplete="tel"
                placeholder="09XXXXXXXXX"
                :description:trailing="__('Used by MIS to update you on pending transactions.')"
            />

            <!-- Password -->
            <flux:input
                name="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <!-- Confirm Password -->
            <flux:input
                name="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Confirm password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <div class="flex items-center justify-end">
                <flux:button type="submit" variant="primary" class="w-full" data-test="register-user-button">
                    {{ __('Create account') }}
                </flux:button>
            </div>
        </form>

        <div class="space-x-1 rtl:space-x-reverse text-center text-sm text-zinc-600 dark:text-zinc-400">
            <span>{{ __('Already have an account?') }}</span>
            <flux:link :href="route('login')" wire:navigate>{{ __('Log in') }}</flux:link>
        </div>
    </div>
</x-layouts::auth>
