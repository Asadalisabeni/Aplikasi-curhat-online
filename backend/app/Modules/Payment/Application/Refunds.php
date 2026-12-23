<?php

declare(strict_types=1);

namespace App\Modules\Payment\Application;

use App\Modules\Ledger\Contracts\JournalLine;
use App\Modules\Ledger\Contracts\JournalRequest;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Ledger\Domain\AccountCode as A;
use App\Modules\Notification\Contracts\Notifier;
use App\Modules\Payment\Domain\Commission;
use App\Modules\Payment\Domain\OrderStatus;
use App\Modules\Payment\Domain\RefundCase;
use App\Modules\Payment\Domain\RefundStatus;
use App\Modules\Payment\Infrastructure\Gateway\PaymentGateway;
use App\Modules\Payment\Infrastructure\Gateway\RefundCommand;
use App\Modules\Payment\Infrastructure\Gateway\RefundOutcome;
use App\Modules\Payment\Models\Order;
use App\Modules\Payment\Models\PaymentTransaction;
use App\Modules\Payment\Models\Refund;
use App\Shared\Exceptions\DomainProblem;
use App\Shared\Outbox\Outbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Refund lifecycle. Creating a refund books the obligation immediately (the professional's and the platform's
 * parts move to "refund payable"); the gateway call happens after commit through the outbox. Channels the
 * gateway cannot refund become "manual_required" for finance, who complete them with a bank reference.
 */
final class Refunds
{
    public const OUTBOX_TYPE = 'payment.refund.execute';

    public function __construct(
        private readonly Ledger $ledger,
        private readonly PaymentGateway $gateway,
        private readonly Outbox $outbox,
        private readonly PaymentHistory $history,
        private readonly Notifier $notifier,
    ) {}

    public function create(Order $order, int $amountMinor, RefundCase $case, ?string $reason, ?string $actorId): Refund
    {
        return DB::transaction(function () use ($order, $amountMinor, $case, $reason, $actorId): Refund {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $txn = $order->paidTransaction() ?? throw new DomainProblem('not-refundable', __('payment.not_refundable'), 409);
            if ($order->client_fee_minor > 0) {
                // No channel charges the client a fee yet (D-05/D-21); refunding fees needs its own rule first.
                throw new DomainProblem('not-refundable', __('payment.not_refundable'), 409);
            }
            $refundable = $order->gross_minor - $order->refunded_minor;
            if ($amountMinor <= 0 || $amountMinor > $refundable) {
                throw new DomainProblem('refund-amount', __('payment.refund_amount', ['max' => $refundable]), 422);
            }

            // Same split as the order; never take more from the professional than they were credited.
            $split = Commission::split($amountMinor, $order->commission_bps);
            $proLeft = $order->professional_amount_minor - (int) $order->refunds()->sum('professional_part_minor');
            $proPart = min($split['professional'], $proLeft);
            $platformPart = $amountMinor - $proPart;

            $refund = Refund::query()->create([
                'reference' => 'RF-'.now()->format('Ym').'-'.Str::upper(Str::random(8)),
                'order_id' => $order->id,
                'payment_transaction_id' => $txn->id,
                'currency' => $order->currency,
                'amount_minor' => $amountMinor,
                'professional_part_minor' => $proPart,
                'platform_part_minor' => $platformPart,
                'case' => $case,
                'reason' => $reason,
                'status' => RefundStatus::Pending,
                'requested_by' => $actorId,
            ]);

            // Released earnings sit in "available"; earlier ones still in "pending".
            $proAccount = $order->earnings_released_at === null ? A::ProfessionalPending : A::ProfessionalAvailable;
            $this->ledger->post(new JournalRequest('refund_created', 'refund', $refund->id, $order->currency, [
                JournalLine::debit($proAccount, $proPart, $order->professional_id),
                JournalLine::debit(A::CommissionRevenue, $platformPart),
                JournalLine::credit(A::RefundPayable, $amountMinor),
            ], 'refund:'.$refund->id, $actorId));

            $refunded = $order->refunded_minor + $amountMinor;
            $orderFrom = $order->status->value;
            $orderTo = $refunded >= $order->gross_minor ? OrderStatus::Refunded : OrderStatus::PartiallyRefunded;
            $order->forceFill(['refunded_minor' => $refunded, 'status' => $orderTo])->save();
            $this->history->record('order', $order->id, $orderFrom, $orderTo->value, $actorId, 'order.refund_created', ['refund_id' => $refund->id]);
            $this->history->record('refund', $refund->id, null, RefundStatus::Pending->value, $actorId, 'refund.created', [
                'order_id' => $order->id, 'amount_minor' => $amountMinor, 'case' => $case->value,
                'professional_part_minor' => $proPart, 'platform_part_minor' => $platformPart,
            ], $reason);

            $this->outbox->record(self::OUTBOX_TYPE, ['refund_id' => $refund->id]);

            return $refund;
        });
    }

    /** A second captured payment for an already-paid order: refund all of it; nothing was earned. */
    public function forDuplicate(Order $order, PaymentTransaction $duplicate): Refund
    {
        $refund = Refund::query()->create([
            'reference' => 'RF-'.now()->format('Ym').'-'.Str::upper(Str::random(8)),
            'order_id' => $order->id,
            'payment_transaction_id' => $duplicate->id,
            'currency' => $duplicate->currency,
            'amount_minor' => $duplicate->amount_minor,
            'professional_part_minor' => 0,
            'platform_part_minor' => 0,
            'case' => RefundCase::DuplicatePayment,
            'status' => RefundStatus::Pending,
        ]);
        $this->history->record('refund', $refund->id, null, RefundStatus::Pending->value, null, 'refund.created', [
            'order_id' => $order->id, 'amount_minor' => $refund->amount_minor, 'case' => RefundCase::DuplicatePayment->value,
        ]);
        $this->outbox->record(self::OUTBOX_TYPE, ['refund_id' => $refund->id]);

        return $refund;
    }

    /** Outbox handler: ask the gateway. Never throws for a definitive answer, so it is not retried needlessly. */
    public function execute(string $refundId): void
    {
        $refund = Refund::query()->with('transaction')->find($refundId);
        if ($refund === null || ! in_array($refund->status, [RefundStatus::Pending, RefundStatus::Failed], true)) {
            return;
        }
        $paymentId = $refund->transaction->gateway_payment_id;
        if ($paymentId === null || $refund->transaction->gateway !== $this->gateway->name()) {
            $this->setStatus($refund, RefundStatus::ManualRequired, null, 'refund.manual_required', ['why' => 'no_gateway_payment']);

            return;
        }

        $outcome = $this->gateway->refund(new RefundCommand(
            referenceId: $refund->reference,
            paymentId: $paymentId,
            amountMinor: $refund->amount_minor,
            currency: $refund->currency,
            reason: $refund->case === RefundCase::DuplicatePayment ? 'DUPLICATE' : 'CANCELLATION',
        ));

        DB::transaction(function () use ($refund, $outcome): void {
            $refund->forceFill(['gateway_ref' => $outcome->gatewayRef ?? $refund->gateway_ref, 'failure_code' => $outcome->failureCode])->save();
            match ($outcome->status) {
                RefundOutcome::SUCCEEDED => $this->succeeded($refund),
                RefundOutcome::PENDING => $this->setStatus($refund, RefundStatus::Processing, null, 'refund.processing'),
                RefundOutcome::FAILED => $this->setStatus($refund, RefundStatus::ManualRequired, null, 'refund.failed', ['failure_code' => $outcome->failureCode]),
                default => $this->setStatus($refund, RefundStatus::ManualRequired, null, 'refund.manual_required', ['failure_code' => $outcome->failureCode]),
            };
        });
    }

    /** Refund webhook (refund.succeeded / refund.failed), matched by our reference. */
    public function applyGatewayResult(string $reference, string $status, ?string $failureCode): void
    {
        DB::transaction(function () use ($reference, $status, $failureCode): void {
            $refund = Refund::query()->lockForUpdate()->where('reference', $reference)->first();
            if ($refund === null || ! $refund->isOpen()) {
                return;
            }
            if ($status === RefundOutcome::SUCCEEDED) {
                $this->succeeded($refund);
            } else {
                $refund->forceFill(['failure_code' => $failureCode])->save();
                $this->setStatus($refund, RefundStatus::ManualRequired, null, 'refund.failed', ['failure_code' => $failureCode]);
            }
        });
    }

    /** Finance paid the client back by bank transfer (channels without API refunds, failed refunds). */
    public function completeManually(Refund $refund, string $bankReference, string $actorId): Refund
    {
        return DB::transaction(function () use ($refund, $bankReference, $actorId): Refund {
            $locked = Refund::query()->lockForUpdate()->findOrFail($refund->id);
            if ($locked->status !== RefundStatus::ManualRequired) {
                throw new DomainProblem('invalid-transition', __('payment.invalid_transition'), 409);
            }
            $locked->forceFill(['manual_reference' => $bankReference, 'completed_by' => $actorId, 'completed_at' => now()])->save();
            $this->ledger->post(new JournalRequest('refund_paid_manually', 'refund', $locked->id, $locked->currency, [
                JournalLine::debit(A::RefundPayable, $locked->amount_minor),
                JournalLine::credit(A::Bank, $locked->amount_minor),
            ], 'refund-paid:'.$locked->id, $actorId));
            $this->setStatus($locked, RefundStatus::CompletedManually, $actorId, 'refund.completed_manually');

            return $locked;
        });
    }

    private function succeeded(Refund $refund): void
    {
        // Paid back from the gateway balance.
        $this->ledger->post(new JournalRequest('refund_paid', 'refund', $refund->id, $refund->currency, [
            JournalLine::debit(A::RefundPayable, $refund->amount_minor),
            JournalLine::credit(A::GatewayClearing, $refund->amount_minor),
        ], 'refund-paid:'.$refund->id));
        $refund->forceFill(['completed_at' => now()])->save();
        $this->setStatus($refund, RefundStatus::Succeeded, null, 'refund.succeeded');
    }

    /** @param  array<string, mixed>  $context */
    private function setStatus(Refund $refund, RefundStatus $to, ?string $actorId, string $action, array $context = []): void
    {
        $from = $refund->status->value;
        $refund->forceFill(['status' => $to])->save();
        if (in_array($to, [RefundStatus::Succeeded, RefundStatus::CompletedManually], true)) {
            $clientId = Order::query()->whereKey($refund->order_id)->value('client_id');
            if (is_string($clientId)) {
                $this->notifier->notify($clientId, 'refund.completed', 'refund:'.$refund->id, ['reference' => $refund->reference], ['refund_id' => $refund->id]);
            }
        }
        $this->history->record('refund', $refund->id, $from, $to->value, $actorId, $action, $context + ['amount_minor' => $refund->amount_minor]);
    }
}
