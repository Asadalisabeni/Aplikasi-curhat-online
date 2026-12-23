<?php

declare(strict_types=1);

namespace App\Modules\Payment\Http\Controllers;

use App\Modules\Payment\Application\Checkout;
use App\Modules\Payment\Application\PaymentProcessor;
use App\Modules\Payment\Models\Order;
use App\Modules\Payment\Models\PaymentTransaction;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CheckoutController
{
    public function __construct(private readonly Checkout $checkout, private readonly PaymentProcessor $processor) {}

    /**
     * Start paying for a held appointment. Returns the gateway's hosted payment page; the app opens it in a
     * browser tab. Requires an Idempotency-Key. Price and commission come from the server only.
     */
    public function store(Request $request, string $appointmentId): JsonResponse
    {
        $txn = $this->checkout->start($appointmentId, (string) $request->user()?->getAuthIdentifier());

        return new JsonResponse(['data' => $this->present($txn->order()->firstOrFail(), $txn)], 201);
    }

    /** Payment state for the app to poll after returning from the payment page. Re-checks the gateway. */
    public function show(Request $request, string $appointmentId): JsonResponse
    {
        $order = Order::query()->where('appointment_id', $appointmentId)
            ->where('client_id', (string) $request->user()?->getAuthIdentifier())->first()
            ?? throw new DomainProblem('not-found', __('problems.not_found'), 404);
        $txn = $order->transactions()->latest()->first();
        if ($txn !== null) {
            $txn = $this->processor->sync($txn);
        }

        return new JsonResponse(['data' => $this->present($order->refresh(), $txn)]);
    }

    /** @return array<string, mixed> */
    private function present(Order $order, ?PaymentTransaction $txn): array
    {
        return [
            'order_reference' => $order->reference,
            'order_status' => $order->status->value,
            'currency' => $order->currency,
            'amount_minor' => $order->gross_minor + $order->client_fee_minor,
            'refunded_minor' => $order->refunded_minor,
            'payment_status' => $txn?->status->value,
            'checkout_url' => $txn?->status->value === 'pending' ? $txn->checkout_url : null,
            'expires_at' => $txn?->expires_at?->toIso8601String(),
        ];
    }
}
