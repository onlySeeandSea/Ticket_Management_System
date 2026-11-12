<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * Only allows addresses on the domains listed in HELPDESK_ALLOWED_EMAIL_DOMAINS.
 * Subdomains are accepted (e.g. "students.university.edu.ph" for "university.edu.ph").
 * When no domains are configured the rule passes (local development).
 */
class InstitutionalEmail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $allowed = config('helpdesk.allowed_email_domains', []);

        if ($allowed === [] || ! is_string($value)) {
            return;
        }

        $domain = Str::lower(Str::after($value, '@'));

        foreach ($allowed as $allowedDomain) {
            if ($domain === $allowedDomain || Str::endsWith($domain, '.'.$allowedDomain)) {
                return;
            }
        }

        $fail(__('Please use your institutional email address (:domains).', [
            'domains' => implode(', ', array_map(fn ($d) => '@'.$d, $allowed)),
        ]));
    }
}
