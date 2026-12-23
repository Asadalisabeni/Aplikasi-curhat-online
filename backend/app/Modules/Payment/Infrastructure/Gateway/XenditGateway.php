<?php

declare(strict_types=1);

namespace App\Modules\Payment\Infrastructure\Gateway;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Xendit adapter (DL-005), per docs.xendit.co as read on 23 Dec 2026:
 * - Payment Sessions: POST /sessions, GET /sessions/{id}; webhooks payment_session.completed / .expired.
 * - Refunds: POST /v3/refunds (api-version 2024-11-11) with the payment_id; webhooks refund.succeeded / .failed.
 * - Webhooks carry the dashboard token in the x-callback-token header.
 *
 * ⚠ To verify in the sandbox before production: amounts are sent in whole currency units (the docs read did not
 * state the unit for sessions/refunds), and which channels each country enables.
 */
final class XenditGateway implements PaymentGateway
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $secretKey,
        private readonly ?string $webhookToken,
        private readonly string $refundApiVersion,
        private readonly int $timeoutSeconds,
    ) {}

    public function name(): string
    {
        return 'xendit';
    }

    public function createSession(CheckoutRequest $request): GatewaySession
    {
        $response = $this->http()->post('/sessions', [
            'reference_id' => $request->referenceId,
            'session_type' => 'PAY',
            'mode' => 'PAYMENT_LINK',
            'amount' => MinorUnits::toMajor($request->amountMinor, $request->currency),
            'currency' => $request->currency,
            'country' => $request->countryCode,
            'description' => $request->description,
            'expires_at' => $request->expiresAt->utc()->toIso8601ZuluString(),
            'locale' => 'id',
        ]);
        if (! $response->successful() || ! is_string($response->json('payment_session_id')) || ! is_string($response->json('payment_link_url'))) {
            throw new RuntimeException('Xendit session creation failed with HTTP '.$response->status().'.');
        }

        return new GatewaySession(
            (string) $response->json('payment_session_id'),
            (string) $response->json('payment_link_url'),
            is_string($response->json('expires_at')) ? CarbonImmutable::parse((string) $response->json('expires_at')) : $request->expiresAt,
        );
    }

    public function fetchSession(string $gatewayRef): SessionState
    {
        $response = $this->http()->get('/sessions/'.rawurlencode($gatewayRef));
        if (! $response->successful()) {
            throw new RuntimeException('Xendit session lookup failed with HTTP '.$response->status().'.');
        }

        return new SessionState(
            match ((string) $response->json('status')) {
                'COMPLETED' => SessionState::COMPLETED,
                'EXPIRED' => SessionState::EXPIRED,
                'CANCELED' => SessionState::CANCELED,
                default => SessionState::ACTIVE,
            },
            is_string($response->json('payment_id')) ? (string) $response->json('payment_id') : null,
        );
    }

    public function refund(RefundCommand $command): RefundOutcome
    {
        $response = $this->http()->withHeaders(['api-version' => $this->refundApiVersion])->post('/v3/refunds', [
            'reference_id' => $command->referenceId,
            'payment_id' => $command->paymentId,
            'amount' => MinorUnits::toMajor($command->amountMinor, $command->currency),
            'reason' => $command->reason,
        ]);

        if ($response->status() === 409) {
            // Same reference_id already submitted: the result arrives by webhook.
            return new RefundOutcome(RefundOutcome::PENDING);
        }
        if ($response->clientError()) {
            // e.g. a channel that cannot be refunded via API (Virtual Account is not listed as refundable).
            return new RefundOutcome(RefundOutcome::UNSUPPORTED, null, substr((string) ($response->json('error_code') ?? 'HTTP_'.$response->status()), 0, 64));
        }
        if (! $response->successful()) {
            throw new RuntimeException('Xendit refund failed with HTTP '.$response->status().'.');
        }

        return new RefundOutcome(
            match ((string) $response->json('status')) {
                'SUCCEEDED' => RefundOutcome::SUCCEEDED,
                'FAILED' => RefundOutcome::FAILED,
                default => RefundOutcome::PENDING,
            },
            is_string($response->json('refund_id')) ? (string) $response->json('refund_id') : null,
            is_string($response->json('failure_code')) ? (string) $response->json('failure_code') : null,
        );
    }

    public function verifyWebhook(?string $token): bool
    {
        return filled($this->webhookToken) && is_string($token) && hash_equals((string) $this->webhookToken, $token);
    }

    public function parseWebhook(array $body): ?WebhookNotice
    {
        $event = is_string($body['event'] ?? null) ? $body['event'] : '';
        $data = is_array($body['data'] ?? null) ? $body['data'] : [];

        if (in_array($event, ['payment_session.completed', 'payment_session.expired'], true) && is_string($data['payment_session_id'] ?? null)) {
            return new WebhookNotice(WebhookNotice::SESSION, $event, $event.':'.$data['payment_session_id'], $data['payment_session_id']);
        }
        if (in_array($event, ['refund.succeeded', 'refund.failed'], true) && is_string($data['refund_id'] ?? null)) {
            return new WebhookNotice(
                WebhookNotice::REFUND, $event, $event.':'.$data['refund_id'], $data['refund_id'],
                is_string($data['reference_id'] ?? null) ? $data['reference_id'] : null,
                $event === 'refund.succeeded' ? RefundOutcome::SUCCEEDED : RefundOutcome::FAILED,
                is_string($data['failure_code'] ?? null) ? $data['failure_code'] : null,
            );
        }

        return null;
    }

    private function http(): PendingRequest
    {
        if (blank($this->secretKey)) {
            throw new RuntimeException('XENDIT_SECRET_KEY is not configured.');
        }

        return Http::baseUrl($this->baseUrl)->withBasicAuth((string) $this->secretKey, '')
            ->acceptJson()->asJson()->timeout($this->timeoutSeconds)->retry(2, 300, fn (\Throwable $e) => $e instanceof ConnectionException, throw: false);
    }
}
