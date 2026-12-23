<?php

declare(strict_types=1);

namespace App\Modules\Payment\Application;

use App\Modules\Booking\Contracts\AppointmentDirectory;
use App\Modules\Ledger\Contracts\JournalLine;
use App\Modules\Ledger\Contracts\JournalRequest;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Ledger\Domain\AccountCode as A;
use App\Modules\Payment\Domain\OrderStatus;
use App\Modules\Payment\Domain\RefundCase;
use App\Modules\Payment\Domain\TransactionStatus;
use App\Modules\Payment\Infrastructure\Gateway\PaymentGateway;
use App\Modules\Payment\Infrastructure\Gateway\SessionState;
use App\Modules\Payment\Models\Order;
use App\Modules\Payment\Models\PaymentTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Applies the gateway's authoritative status to a payment. Called by webhooks, by the sync job (missed
 * webhooks) and by the local simulator. Safe to call any number of times.
 */
final class PaymentProcessor
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly Ledger $ledger,
        private readonly AppointmentDirectory $appointments,
        private readonly Refunds $refunds,
        private readonly PaymentHistory $history,
    ) {}

    public function sync(PaymentTransaction $txn): PaymentTransaction
    {
        if ($txn->gateway_ref === null || ! in_array($txn->status, [TransactionStatus::Pending, TransactionStatus::Created], true)) {
            return $txn;
        }
        $state = $this->gateway->fetchSession($txn->gateway_ref);

        return match ($state->status) {
            SessionState::COMPLETED => $this->captured($txn, $state->paymentId),
            SessionState::EXPIRED, SessionState::CANCELED => $this->expired($txn),
            default => $txn,
        };
    }

    /** Re-checks payments whose webhook may have been missed. */
    public function syncStale(int $olderThanMinutes = 2, int $limit = 200): int
    {
        $n = 0;
        PaymentTransaction::query()->where('status', TransactionStatus::Pending->value)
            ->where('created_at', '<', now()->subMinutes($olderThanMinutes))->orderBy('created_at')->limit($limit)->get()
            ->each(function (PaymentTransaction $t) use (&$n): void {
                try {
                    $before = $t->status;
                    if ($this->sync($t)->status !== $before) {
                        $n++;
                    }
                } catch (\Throwable $e) {
                    Log::warning('payment.sync_failed', ['transaction_id' => $t->id, 'error' => $e::class]);
                }
            });

        return $n;
    }

    private function captured(PaymentTransaction $txn, ?string $paymentId): PaymentTransaction
    {
        return DB::transaction(function () use ($txn, $paymentId): PaymentTransaction {
            $order = Order::query()->lockForUpdate()->findOrFail($txn->order_id);
            $locked = PaymentTransaction::query()->lockForUpdate()->findOrFail($txn->id);
            if (! in_array($locked->status, [TransactionStatus::Pending, TransactionStatus::Created], true)) {
                return $locked;
            }
            $from = $locked->status->value;

            // Double payment: the order already has a successful payment. Keep the money apart and refund it.
            if ($order->status !== OrderStatus::PendingPayment && $order->paidTransaction() !== null) {
                $locked->forceFill(['status' => TransactionStatus::Duplicate, 'gateway_payment_id' => $paymentId, 'paid_at' => now()])->save();
                $this->history->record('payment', $locked->id, $from, TransactionStatus::Duplicate->value, null, 'payment.duplicate', ['order_id' => $order->id, 'amount_minor' => $locked->amount_minor]);
                $this->ledger->post(new JournalRequest('payment_duplicate', 'payment', $locked->id, $locked->currency, [
                    JournalLine::debit(A::GatewayClearing, $locked->amount_minor),
                    JournalLine::credit(A::RefundPayable, $locked->amount_minor),
                ], 'duplicate:'.$locked->id));
                $this->refunds->forDuplicate($order, $locked);
                Log::warning('payment.duplicate_captured', ['order_id' => $order->id, 'transaction_id' => $locked->id]);

                return $locked;
            }

            $locked->forceFill(['status' => TransactionStatus::Paid, 'gateway_payment_id' => $paymentId, 'paid_at' => now()])->save();
            $this->history->record('payment', $locked->id, $from, TransactionStatus::Paid->value, null, 'payment.captured', [
                'order_id' => $order->id, 'amount_minor' => $locked->amount_minor, 'gateway' => $locked->gateway,
            ]);

            $orderFrom = $order->status->value;
            $order->forceFill(['status' => OrderStatus::Paid, 'paid_at' => now()])->save();
            $this->history->record('order', $order->id, $orderFrom, OrderStatus::Paid->value, null, 'order.paid', ['gross_minor' => $order->gross_minor]);

            // Gateway fees are unknown until settlement and are booked then (DL-005).
            $this->ledger->post(new JournalRequest('payment_captured', 'order', $order->id, $order->currency, [
                JournalLine::debit(A::GatewayClearing, $locked->amount_minor),
                JournalLine::credit(A::ProfessionalPending, $order->professional_amount_minor, $order->professional_id),
                JournalLine::credit(A::CommissionRevenue, $order->platform_fee_minor),
                JournalLine::credit(A::ClientFeeRevenue, $order->client_fee_minor),
            ], 'capture:'.$locked->id));

            if (! $this->appointments->confirmPaid($order->appointment_id)) {
                // Paid after the slot was released (or cancelled meanwhile): refund in full.
                $this->refunds->create($order, $order->gross_minor, RefundCase::LatePayment, null, null);
                Log::warning('payment.late_capture_refunded', ['order_id' => $order->id]);
            }

            return $locked;
        });
    }

    private function expired(PaymentTransaction $txn): PaymentTransaction
    {
        return DB::transaction(function () use ($txn): PaymentTransaction {
            $order = Order::query()->lockForUpdate()->findOrFail($txn->order_id);
            $locked = PaymentTransaction::query()->lockForUpdate()->findOrFail($txn->id);
            if ($locked->status !== TransactionStatus::Pending) {
                return $locked;
            }
            $locked->forceFill(['status' => TransactionStatus::Expired])->save();
            $this->history->record('payment', $locked->id, TransactionStatus::Pending->value, TransactionStatus::Expired->value, null, 'payment.expired', ['order_id' => $order->id]);

            $stillOpen = $order->transactions()->where('status', TransactionStatus::Pending->value)->exists();
            if ($order->status === OrderStatus::PendingPayment && ! $stillOpen) {
                $order->forceFill(['status' => OrderStatus::Expired])->save();
                $this->history->record('order', $order->id, OrderStatus::PendingPayment->value, OrderStatus::Expired->value, null, 'order.expired');
                $this->appointments->releaseUnpaid($order->appointment_id);
            }

            return $locked;
        });
    }
}
