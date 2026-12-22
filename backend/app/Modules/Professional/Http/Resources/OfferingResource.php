<?php

declare(strict_types=1);

namespace App\Modules\Professional\Http\Resources;

use App\Modules\Professional\Models\ServiceOffering;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ServiceOffering */
final class OfferingResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'method' => $this->method->value,
            'duration_min' => $this->duration_min,
            'price_minor' => $this->price_minor,
            'currency' => $this->currency,
        ];
    }
}
