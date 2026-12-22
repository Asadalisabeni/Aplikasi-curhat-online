<?php

declare(strict_types=1);

namespace App\Modules\Professional\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ApplicationRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'category' => [$required, 'string', Rule::exists('professional_categories', 'code')],
            'public_name' => [$required, 'string', 'min:3', 'max:150'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'years_experience' => [$required, 'integer', 'min:0', 'max:60'],
            'languages' => [$required, 'array', 'min:1', 'max:5'],
            'languages.*' => ['string', Rule::in((array) config('professional.languages'))],
            'specializations' => [$required, 'array', 'min:1', 'max:8'],
            'specializations.*' => ['string', 'distinct', Rule::exists('specializations', 'code')->where('is_active', true)],
            'timezone' => ['sometimes', 'string', 'timezone:all'],
        ];
    }
}
