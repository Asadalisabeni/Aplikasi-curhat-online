<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests\Concerns;

use Illuminate\Validation\Rules\Password;

trait PasswordRules
{
    /** @return list<mixed> NIST 800-63B style: length + breach check, no composition rules. */
    protected function passwordRules(): array
    {
        $rule = Password::min(10)->max(128);
        if (config('identity.check_breached_passwords')) {
            $rule = $rule->uncompromised();
        }

        return ['required', 'string', $rule];
    }
}
