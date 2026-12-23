<?php

declare(strict_types=1);

namespace App\Modules\Payment\Infrastructure\Gateway;

/** docs/04-payments/payment-and-commission.md §2. The app never sees card data: the gateway hosts the payment page. */
interface PaymentGateway
{
    public function name(): string;

    public function createSession(CheckoutRequest $request): GatewaySession;

    /** Authoritative status, always re-fetched from the gateway (webhooks only trigger this). */
    public function fetchSession(string $gatewayRef): SessionState;

    public function refund(RefundCommand $command): RefundOutcome;

    /** Checks the webhook's authenticity (e.g. Xendit x-callback-token). */
    public function verifyWebhook(?string $token): bool;

    /** @param  array<string, mixed>  $body */
    public function parseWebhook(array $body): ?WebhookNotice;
}
