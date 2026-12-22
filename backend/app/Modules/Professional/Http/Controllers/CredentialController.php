<?php

declare(strict_types=1);

namespace App\Modules\Professional\Http\Controllers;

use App\Modules\Professional\Application\ProfessionalOnboarding;
use App\Modules\Professional\Http\Requests\CredentialRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class CredentialController
{
    use CurrentProfessional;

    public function __construct(private readonly ProfessionalOnboarding $onboarding) {}

    /** Upload a credential document (PDF/JPG/PNG). The file is encrypted before storage. */
    public function store(CredentialRequest $request): JsonResponse
    {
        /** @var array{type: string, number: string, issuer: string, issued_on?: string|null, expires_on?: string|null} $data */
        $data = $request->safe()->except('file');
        $credential = $this->onboarding->addCredential($this->profile($request), $data, $request->file('file'));

        return new JsonResponse(['data' => [
            'id' => $credential->id,
            'type' => $credential->type->value,
            'number' => $credential->maskedNumber(),
            'status' => $credential->status->value,
        ]], 201);
    }

    public function destroy(Request $request, string $credentialId): Response
    {
        $profile = $this->profile($request);
        $credential = $profile->credentials()->whereKey($credentialId)->firstOrFail();
        $this->onboarding->removeCredential($profile, $credential);

        return response()->noContent();
    }
}
