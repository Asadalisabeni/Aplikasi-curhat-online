<?php

declare(strict_types=1);

namespace App\Modules\Payment\Http\Controllers;

use App\Modules\Payment\Application\PaymentProcessor;
use App\Modules\Payment\Application\Refunds;
use App\Modules\Payment\Infrastructure\Gateway\PaymentGateway;
use App\Modules\Payment\Infrastructure\Gateway\WebhookNotice;
use App\Modules\Payment\Models\PaymentTransaction;
use App\Modules\Payment\Models\WebhookEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Xendit webhooks. Authenticated by x-callback-token; deduplicated per event; the payment status itself is
 * always re-fetched from the API, never taken from the body (a forged body cannot mark anything paid).
 */
final class XenditWebhookController
{
    public function __invoke(Request $request, PaymentGateway $gateway, PaymentProcessor $processor, Refunds $refunds): Response
    {
        if ($gateway->name() !== 'xendit' || ! $gateway->verifyWebhook($request->header('x-callback-token'))) {
            Log::warning('payment.webhook_rejected', ['ip' => $request->ip()]);

            return new Response('', 401);
        }
        $body = json_decode($request->getContent(), true);
        $notice = is_array($body) ? $gateway->parseWebhook($body) : null;
        if ($notice === null) {
            return new Response('', 200); // not an event we act on; acknowledge so it is not retried
        }

        try {
            $event = DB::transaction(fn () => WebhookEvent::query()->create([
                'gateway' => 'xendit',
                'event_key' => $notice->eventKey,
                'event_type' => $notice->eventType,
                'body_sha256' => hash('sha256', $request->getContent()),
                'received_at' => now(),
            ]));
        } catch (UniqueConstraintViolationException) {
            return new Response('', 200); // already received
        }

        if ($notice->kind === WebhookNotice::SESSION) {
            $txn = PaymentTransaction::query()->where('gateway', 'xendit')->where('gateway_ref', $notice->ref)->first();
            if ($txn !== null) {
                $processor->sync($txn);
            }
        } elseif ($notice->kind === WebhookNotice::REFUND && $notice->referenceId !== null && $notice->status !== null) {
            $refunds->applyGatewayResult($notice->referenceId, $notice->status, $notice->failureCode);
        }
        $event->forceFill(['processed_at' => now()])->save();

        return new Response('', 200);
    }
}
