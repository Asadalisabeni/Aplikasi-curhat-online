<?php

declare(strict_types=1);

namespace App\Modules\Professional\Http\Requests;

use App\Modules\Professional\Domain\CredentialType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CredentialRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(CredentialType::class)],
            'number' => ['required', 'string', 'min:3', 'max:64'],
            'issuer' => ['required', 'string', 'min:2', 'max:150'],
            'issued_on' => ['nullable', 'date', 'before_or_equal:today'],
            // A practice licence must carry an expiry date so expired licences can be detected.
            'expires_on' => ['nullable', 'required_if:type,'.CredentialType::PracticeLicense->value, 'date', 'after:today'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.(int) config('professional.credential_max_kb')],
        ];
    }
}
