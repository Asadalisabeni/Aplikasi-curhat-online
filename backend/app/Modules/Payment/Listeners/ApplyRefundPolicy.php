<?php

declare(strict_types=1);

namespace App\Modules\Payment\Listeners;

use App\Modules\Booking\Contracts\AppointmentCancelled;
use App\Modules\Payment\Application\Earnings;
use App\Modules\Payment\Application\Refunds;
use App\Modules\Payment\Domain\OrderStatus;
use App\Modules\Payment\Domain\RefundPolicy;
use App\Modules\Payment\Models\Order;
use App\Modules\Settings\Contracts\Settings;
use Carbon\CarbonImmutable;

/** Runs inside the cancelling transaction: the refund and its ledger entries commit together with it. */
final class ApplyRefundPolicy
{
    public function __construct(private readonly Refunds $refunds, private readonly Earnings $earnings, private readonly Settings $settings) {}

    public function handle(AppointmentCancelled $event): void
    {
        $order = Order::query()->where('appointment_id', $event->appointment->id)->where('status', OrderStatus::Paid->value)->first();
        if ($order === null) {
            return; // confirmed without a payment (dev/staging confirmation, DL-004)
        }
        $policy = new RefundPolicy(
            (int) $this->settings->get('refund.full_refund_hours', null, 24),
            (int) $this->settings->get('refund.late_cancel_percent', null, 50),
        );
        ['case' => $case, 'percent' => $percent] = $policy->forCancellation($event->by, $event->appointment->startsAt, CarbonImmutable::now());
        $amount = RefundPolicy::amount($order->gross_minor, $percent);

        if ($amount > 0) {
            $this->refunds->create($order, $amount, $case, $event->reason, $event->actorId);
        }
        if ($amount < $order->gross_minor) {
            // The kept part is earned like a delivered session and released after the dispute window.
            $this->earnings->serviceEnded($order->appointment_id, $case->value);
        }
    }
}
