<?php

declare(strict_types=1);

namespace App\Modules\Payment\Infrastructure\Gateway;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Simulated gateway for local development and automated tests (refused in production). Sessions are completed
 * or expired with `php artisan payments:simulate` or from tests; it accepts no webhooks.
 */
final class FakeGateway implements PaymentGateway
{
    public const REFUND_MODE_KEY = 'fakepay:refund-mode';

    public function name(): string
    {
        return 'fake';
    }

    public function createSession(CheckoutRequest $request): GatewaySession
    {
        $ref = 'fake_ps_'.Str::lower((string) Str::ulid());
        Cache::put('fakepay:'.$ref, ['status' => SessionState::ACTIVE, 'payment_id' => null, 'amount' => $request->amountMinor], 86400);

        return new GatewaySession($ref, rtrim((string) config('app.url'), '/').'/fake-pay/'.$ref, $request->expiresAt);
    }

    public function fetchSession(string $gatewayRef): SessionState
    {
        $s = Cache::get('fakepay:'.$gatewayRef);

        return is_array($s) ? new SessionState((string) $s['status'], $s['payment_id'] ?? null) : new SessionState(SessionState::EXPIRED);
    }

    public function refund(RefundCommand $command): RefundOutcome
    {
        $mode = (string) Cache::get(self::REFUND_MODE_KEY, RefundOutcome::SUCCEEDED);

        return new RefundOutcome($mode, $mode === RefundOutcome::UNSUPPORTED ? null : 'fake_rfd_'.Str::lower((string) Str::ulid()));
    }

    public function verifyWebhook(?string $token): bool
    {
        return false;
    }

    public function parseWebhook(array $body): ?WebhookNotice
    {
        return null;
    }

    public static function complete(string $ref): void
    {
        $s = (array) Cache::get('fakepay:'.$ref, []);
        Cache::put('fakepay:'.$ref, ['status' => SessionState::COMPLETED, 'payment_id' => 'fake_py_'.substr($ref, 8)] + $s, 86400);
    }

    public static function expire(string $ref): void
    {
        $s = (array) Cache::get('fakepay:'.$ref, []);
        Cache::put('fakepay:'.$ref, ['status' => SessionState::EXPIRED] + $s, 86400);
    }
}
