<?php

declare(strict_types=1);

namespace App\Modules\Payment\Application;

use App\Modules\Booking\Contracts\AppointmentDirectory;
use App\Modules\Booking\Domain\AppointmentStatus;
use App\Modules\Payment\Domain\Commission;
use App\Modules\Payment\Domain\OrderStatus;
use App\Modules\Payment\Domain\TransactionStatus;
use App\Modules\Payment\Infrastructure\Gateway\CheckoutRequest;
use App\Modules\Payment\Infrastructure\Gateway\PaymentGateway;
use App\Modules\Payment\Models\Order;
use App\Modules\Payment\Models\PaymentTransaction;
use App\Modules\Professional\Contracts\ProfessionalDirectory;
use App\Shared\Exceptions\DomainProblem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Client pays for a held appointment. Price and commission are taken from the server-side snapshot, never
 * from the app. Repeating checkout while a session is still open returns the same payment page.
 */
final class Checkout
{
    public function __construct(
        private readonly AppointmentDirectory $appointments,
        private readonly ProfessionalDirectory $professionals,
        private readonly CommissionRules $rules,
        private readonly PaymentGateway $gateway,
        private readonly PaymentHistory $history,
    ) {}

    public function start(string $appointmentId, string $clientId): PaymentTransaction
    {
        $appointment = $this->appointments->find($appointmentId);
        if ($appointment === null || $appointment->clientId !== $clientId) {
            throw new DomainProblem('not-found', __('problems.not_found'), 404);
        }
        if (! in_array($appointment->status, [AppointmentStatus::Held, AppointmentStatus::PendingPayment], true)) {
            throw new DomainProblem('not-payable', __('payment.not_payable'), 409);
        }

        $open = PaymentTransaction::query()
            ->whereHas('order', fn ($q) => $q->where('appointment_id', $appointmentId))
            ->where('status', TransactionStatus::Pending->value)->where('expires_at', '>', now()->addMinute())
            ->latest()->first();
        if ($open !== null) {
            return $open;
        }

        $pro = $this->professionals->find($appointment->professionalId)
            ?? throw new DomainProblem('not-payable', __('payment.not_payable'), 409);
        $rule = $this->rules->active($pro->countryCode, $pro->categoryCode)
            ?? throw new DomainProblem('commission-unconfigured', __('payment.commission_unconfigured'), 503);
        $expiresAt = CarbonImmutable::now()->addMinutes(max(10, (int) config('payments.session_minutes', 15)));

        [$order, $txn] = DB::transaction(function () use ($appointment, $clientId, $rule, $expiresAt): array {
            $order = Order::query()->lockForUpdate()->where('appointment_id', $appointment->id)->first();
            if ($order === null) {
                $split = Commission::split($appointment->priceMinor, $rule->commission_bps);
                $order = Order::query()->create([
                    'reference' => 'ORD-'.now()->format('Ym').'-'.Str::upper(Str::random(8)),
                    'appointment_id' => $appointment->id,
                    'client_id' => $clientId,
                    'professional_id' => $appointment->professionalId,
                    'currency' => $appointment->currency,
                    'gross_minor' => $appointment->priceMinor,
                    'platform_fee_minor' => $split['platform'],
                    'professional_amount_minor' => $split['professional'],
                    'commission_bps' => $rule->commission_bps,
                    'commission_rule_id' => $rule->id,
                    'status' => OrderStatus::PendingPayment,
                ]);
                $this->history->record('order', $order->id, null, OrderStatus::PendingPayment->value, $clientId, 'order.created', [
                    'gross_minor' => $order->gross_minor, 'commission_bps' => $order->commission_bps,
                ]);
            } elseif ($order->status !== OrderStatus::PendingPayment) {
                throw new DomainProblem('not-payable', __('payment.not_payable'), 409);
            }

            $txn = PaymentTransaction::query()->create([
                'order_id' => $order->id,
                'gateway' => $this->gateway->name(),
                'currency' => $order->currency,
                'amount_minor' => $order->gross_minor + $order->client_fee_minor,
                'status' => TransactionStatus::Created,
                'expires_at' => $expiresAt,
            ]);
            // Keep the slot for as long as the payment page is open.
            $this->appointments->markPendingPayment($appointment->id, $clientId, $expiresAt);

            return [$order, $txn];
        });

        try {
            $session = $this->gateway->createSession(new CheckoutRequest(
                referenceId: $txn->id,
                amountMinor: $txn->amount_minor,
                currency: $txn->currency,
                countryCode: $pro->countryCode,
                description: (string) config('payments.statement_description').' '.$order->reference,
                expiresAt: $expiresAt,
            ));
        } catch (Throwable $e) {
            Log::warning('payment.session_failed', ['transaction_id' => $txn->id, 'error' => $e::class]);
            $txn->forceFill(['status' => TransactionStatus::Failed])->save();
            $this->history->record('payment', $txn->id, TransactionStatus::Created->value, TransactionStatus::Failed->value, $clientId, 'payment.session_failed');

            throw new DomainProblem('payment-unavailable', __('payment.unavailable'), 502);
        }

        $txn->forceFill([
            'gateway_ref' => $session->ref,
            'checkout_url' => $session->checkoutUrl,
            'expires_at' => $session->expiresAt,
            'status' => TransactionStatus::Pending,
        ])->save();
        $this->history->record('payment', $txn->id, TransactionStatus::Created->value, TransactionStatus::Pending->value, $clientId, 'payment.session_created', [
            'order_id' => $order->id, 'amount_minor' => $txn->amount_minor, 'gateway' => $txn->gateway,
        ]);

        return $txn;
    }
}
