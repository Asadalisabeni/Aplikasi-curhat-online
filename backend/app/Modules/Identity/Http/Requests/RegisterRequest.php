<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Http\Requests\Concerns\PasswordRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RegisterRequest extends FormRequest
{
    use PasswordRules;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'password' => $this->passwordRules(),
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'country_code' => ['required', 'string', 'size:2'],
            'locale' => ['required', Rule::in(config('app.supported_locales'))],
            'timezone' => ['required', 'timezone:all'],
            'display_name' => ['required', 'string', 'min:2', 'max:50'],
            'consents' => ['required', 'array', 'min:1', 'max:10'],
            'consents.*' => ['uuid'],
        ];
    }
}
