<?php

declare(strict_types=1);

namespace App\Modules\Professional\Http\Requests;

use App\Modules\Identity\Contracts\UserDirectory;
use App\Modules\Professional\Domain\ConsultationMethod;
use App\Modules\Settings\Contracts\Settings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class OfferingsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $settings = app(Settings::class);
        $durations = (array) $settings->get('booking.allowed_durations', null, [30, 45, 60, 90]);

        return [
            'offerings' => ['required', 'array', 'min:1', 'max:12'],
            'offerings.*.method' => ['required', Rule::enum(ConsultationMethod::class)],
            'offerings.*.duration_min' => ['required', 'integer', Rule::in($durations)],
            'offerings.*.price_minor' => ['required', 'integer', 'min:1'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $settings = app(Settings::class);
            $country = app(UserDirectory::class)->find((string) $this->user()?->getAuthIdentifier())?->countryCode;
            $min = (int) $settings->get('pricing.min_price_minor', $country, 0);
            $max = (int) $settings->get('pricing.max_price_minor', $country, PHP_INT_MAX);
            $seen = [];
            foreach ((array) $this->input('offerings', []) as $i => $o) {
                $key = ($o['method'] ?? '').'/'.($o['duration_min'] ?? '');
                if (isset($seen[$key])) {
                    $validator->errors()->add("offerings.$i", __('validation.distinct', ['attribute' => 'offering']));
                }
                $seen[$key] = true;
                $price = (int) ($o['price_minor'] ?? 0);
                if ($price < $min || $price > $max) {
                    $validator->errors()->add("offerings.$i.price_minor", __('professional.price_out_of_range', ['min' => $min, 'max' => $max]));
                }
            }
        }];
    }
}
