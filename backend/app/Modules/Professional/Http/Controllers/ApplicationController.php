<?php

declare(strict_types=1);

namespace App\Modules\Professional\Http\Controllers;

use App\Modules\Professional\Application\ProfessionalOnboarding;
use App\Modules\Professional\Http\Requests\ApplicationRequest;
use App\Modules\Professional\Http\Resources\ApplicationResource;
use App\Modules\Professional\Models\ProfessionalProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ApplicationController
{
    use CurrentProfessional;

    public function __construct(private readonly ProfessionalOnboarding $onboarding) {}

    public function show(Request $request): ApplicationResource
    {
        return $this->resource($this->profile($request));
    }

    /** Start a professional application (grants the professional role; bookings stay closed until verified). */
    public function store(ApplicationRequest $request): JsonResponse
    {
        /** @var array{category: string, public_name: string, bio?: string|null, years_experience: int, languages: list<string>, specializations: list<string>, timezone?: string|null} $data */
        $data = $request->validated();
        $profile = $this->onboarding->apply((string) $request->user()?->getAuthIdentifier(), $data);

        return $this->resource($profile)->response()->setStatusCode(201);
    }

    public function update(ApplicationRequest $request): ApplicationResource
    {
        /** @var array{category?: string, public_name?: string, bio?: string|null, years_experience?: int, languages?: list<string>, specializations?: list<string>, timezone?: string} $data */
        $data = $request->validated();

        return $this->resource($this->onboarding->update($this->profile($request), $data));
    }

    /** Submit the application for review by a verification officer. */
    public function submit(Request $request): ApplicationResource
    {
        return $this->resource($this->onboarding->submit($this->profile($request)));
    }

    /** Open or close new bookings (only once verified). */
    public function status(Request $request): ApplicationResource
    {
        $data = $request->validate(['accepting_bookings' => ['required', 'boolean']]);

        return $this->resource($this->onboarding->setAcceptingBookings($this->profile($request), (bool) $data['accepting_bookings']));
    }

    private function resource(ProfessionalProfile $profile): ApplicationResource
    {
        return ApplicationResource::make($profile->load(['specializations', 'credentials', 'offerings', 'verifications']));
    }
}
