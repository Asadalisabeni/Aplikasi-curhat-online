<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Infrastructure\Rtc;

use App\Modules\Consultation\Domain\ParticipantRole;
use Carbon\CarbonImmutable;
use RuntimeException;

/** Issues LiveKit access tokens (HS256 JWT with a "video" grant). */
final class LiveKitProvider implements RtcProvider
{
    public function __construct(
        private readonly ?string $url,
        private readonly ?string $apiKey,
        private readonly ?string $apiSecret,
    ) {}

    public function isConfigured(): bool
    {
        return filled($this->url) && filled($this->apiKey) && filled($this->apiSecret);
    }

    public function grant(string $room, ParticipantRole $role, string $displayName, bool $video, CarbonImmutable $expiresAt): RtcGrant
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('LiveKit is not configured.');
        }
        $now = CarbonImmutable::now();

        $token = Hs256Jwt::encode([
            'iss' => $this->apiKey,
            'sub' => $role->value,
            'name' => $displayName,
            'nbf' => $now->getTimestamp(),
            'exp' => $expiresAt->getTimestamp(),
            'video' => [
                'room' => $room,
                'roomJoin' => true,
                'canPublish' => true,
                'canSubscribe' => true,
                'canPublishData' => false,
                // Voice sessions may not publish a camera track.
                'canPublishSources' => $video ? ['camera', 'microphone'] : ['microphone'],
            ],
        ], (string) $this->apiSecret);

        return new RtcGrant('livekit', (string) $this->url, $room, $token, $expiresAt);
    }

    /**
     * Verifies a LiveKit webhook: the Authorization header is a JWT signed with the API secret whose
     * "sha256" claim is the base64 SHA-256 of the raw body.
     *
     * @return array<string, mixed>|null the decoded event, or null when it is not authentic
     */
    public function verifyWebhook(string $rawBody, ?string $authorization): ?array
    {
        if (! $this->isConfigured() || $authorization === null || $authorization === '') {
            return null;
        }
        $claims = Hs256Jwt::verify(preg_replace('/^Bearer\s+/i', '', $authorization) ?? '', (string) $this->apiSecret, time());
        if ($claims === null || ($claims['iss'] ?? null) !== $this->apiKey) {
            return null;
        }
        if (! hash_equals(base64_encode(hash('sha256', $rawBody, true)), (string) ($claims['sha256'] ?? ''))) {
            return null;
        }
        $event = json_decode($rawBody, true);

        return is_array($event) ? $event : null;
    }
}
