<?php

declare(strict_types=1);

namespace App\Modules\Professional\Http\Controllers;

use App\Modules\Professional\Application\ProfessionalOnboarding;
use App\Modules\Professional\Http\Requests\OfferingsRequest;
use App\Modules\Professional\Http\Resources\OfferingResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class OfferingController
{
    use CurrentProfessional;

    public function __construct(private readonly ProfessionalOnboarding $onboarding) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return OfferingResource::collection($this->profile($request)->offerings()->where('active', true)->orderBy('method')->orderBy('duration_min')->get());
    }

    /** Replace the set of active offerings. Prices are ISO 4217 minor units. */
    public function replace(OfferingsRequest $request): AnonymousResourceCollection
    {
        $profile = $this->profile($request);
        /** @var list<array{method: string, duration_min: int, price_minor: int}> $offerings */
        $offerings = $request->validated('offerings');
        $this->onboarding->replaceOfferings($profile, $offerings);

        return $this->index($request);
    }
}
