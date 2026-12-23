<?php

declare(strict_types=1);

namespace App\Modules\Notification\Infrastructure\Push;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Firebase Cloud Messaging HTTP v1 (one API for Android and, through APNs, iOS). Authenticates with a
 * service account (OAuth 2.0 JWT bearer flow). NOT YET TESTED against Firebase: no credentials exist.
 */
final class FcmPushGateway implements PushGateway
{
    /** @param  array{project_id: string, client_email: string, private_key: string}  $serviceAccount */
    public function __construct(private readonly array $serviceAccount, private readonly int $timeoutSeconds = 10) {}

    public function name(): string
    {
        return 'fcm';
    }

    public function send(string $token, string $platform, string $title, string $body): bool
    {
        $response = Http::withToken($this->accessToken())->timeout($this->timeoutSeconds)->acceptJson()
            ->post('https://fcm.googleapis.com/v1/projects/'.rawurlencode($this->serviceAccount['project_id']).'/messages:send', [
                'message' => [
                    'token' => $token,
                    'notification' => ['title' => $title, 'body' => $body],
                    'android' => ['priority' => 'high', 'notification' => ['visibility' => 'PRIVATE']],
                    'apns' => ['payload' => ['aps' => ['sound' => 'default']]],
                ],
            ]);
        if ($response->status() === 404 || $response->json('error.details.0.errorCode') === 'UNREGISTERED') {
            return false;
        }
        if (! $response->successful()) {
            throw new RuntimeException('FCM send failed with HTTP '.$response->status());
        }

        return true;
    }

    private function accessToken(): string
    {
        return Cache::remember('fcm:access_token', 3000, function (): string {
            $now = time();
            $segments = [
                self::b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR)),
                self::b64(json_encode([
                    'iss' => $this->serviceAccount['client_email'],
                    'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                    'aud' => 'https://oauth2.googleapis.com/token',
                    'iat' => $now, 'exp' => $now + 3600,
                ], JSON_THROW_ON_ERROR)),
            ];
            $signature = '';
            if (! openssl_sign(implode('.', $segments), $signature, $this->serviceAccount['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('Could not sign the FCM service account assertion.');
            }
            $segments[] = self::b64($signature);
            $response = Http::asForm()->timeout($this->timeoutSeconds)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => implode('.', $segments),
            ]);
            $token = $response->json('access_token');
            if (! $response->successful() || ! is_string($token)) {
                throw new RuntimeException('FCM token request failed with HTTP '.$response->status());
            }

            return $token;
        });
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
