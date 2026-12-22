<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use Carbon\CarbonInterface;

final readonly class TokenPair
{
    public function __construct(
        public string $accessToken,
        public CarbonInterface $accessTokenExpiresAt,
        public string $refreshToken,
        public CarbonInterface $refreshTokenExpiresAt,
        public string $familyId,
    ) {}

    /** @return array<string, string> */
    public function toArray(): array
    {
        return [
            'token_type' => 'Bearer',
            'access_token' => $this->accessToken,
            'access_token_expires_at' => $this->accessTokenExpiresAt->toIso8601ZuluString(),
            'refresh_token' => $this->refreshToken,
            'refresh_token_expires_at' => $this->refreshTokenExpiresAt->toIso8601ZuluString(),
        ];
    }
}
