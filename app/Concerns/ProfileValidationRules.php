<?php

namespace App\Concerns;

use App\Enums\Sex;
use App\Enums\UserType;
use App\Models\Department;
use App\Models\User;
use App\Rules\InstitutionalEmail;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

trait ProfileValidationRules
{
    /**
     * Get the validation rules used to validate user profiles.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    protected function profileRules(?int $userId = null): array
    {
        return [
            'name' => $this->nameRules(),
            'email' => $this->emailRules($userId),
        ];
    }

    /**
     * Institutional details collected at registration and editable on the profile.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function institutionalRules(?int $userId = null, bool $selfService = true): array
    {
        return [
            // Visitors have no institutional account; MIS logs them as walk-ins.
            'user_type' => ['required', $selfService
                ? Rule::enum(UserType::class)->only(UserType::selfRegisterable())
                : Rule::enum(UserType::class)],
            // Required for the Clients' Login Sheet (M/F columns).
            'sex' => [$selfService ? 'required' : 'nullable', Rule::enum(Sex::class)],
            'department_id' => [
                Department::active()->exists() ? 'required' : 'nullable',
                'integer',
                Rule::exists(Department::class, 'id')->where('is_active', true)->whereNull('deleted_at'),
            ],
            'id_number' => [
                'nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9\-]+$/',
                $userId === null
                    ? Rule::unique(User::class)
                    : Rule::unique(User::class)->ignore($userId),
            ],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
        ];
    }

    /**
     * Get the validation rules used to validate user names.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function nameRules(): array
    {
        return ['required', 'string', 'max:255'];
    }

    /**
     * Get the validation rules used to validate user emails.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function emailRules(?int $userId = null): array
    {
        return [
            'required',
            'string',
            'email',
            'max:255',
            new InstitutionalEmail,
            $userId === null
                ? Rule::unique(User::class)
                : Rule::unique(User::class)->ignore($userId),
        ];
    }
}
