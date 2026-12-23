<?php

declare(strict_types=1);

namespace App\Modules\Payment\Application;

use App\Modules\Ledger\Contracts\JournalLine;
use App\Modules\Ledger\Contracts\JournalRequest;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Ledger\Domain\AccountCode as A;
use App\Modules\Payment\Domain\OrderStatus;
use App\Modules\Payment\Models\Order;
use App\Modules\Settings\Contracts\Settings;
use App\Shared\Exceptions\DomainProblem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The professional's share is "pending" from payment until the session is done and the dispute window
 * (D-16, settlement.dispute_window_days) has passed; then it becomes "available" for withdrawal.
 */
final class Earnings
{
    /** End reasons whose earnings wait for a human decision instead of being released automatically. */
    public const REVIEW_REASONS = ['safety'];

    public function __construct(private readonly Ledger $ledger, private readonly Settings $settings, private readonly PaymentHistory $history) {}

    public function serviceEnded(string $appointmentId, string $reason): void
    {
        $order = Order::query()->where('appointment_id', $appointmentId)
            ->whereIn('status', [OrderStatus::Paid->value, OrderStatus::PartiallyRefunded->value])->first();
        if ($order === null || $order->service_completed_at !== null) {
            return;
        }
        $review = in_array($reason, self::REVIEW_REASONS, true);
        $order->forceFill(['service_completed_at' => now(), 'completion_reason' => $reason, 'review_required' => $review])->save();
        $this->history->record('order', $order->id, $order->status->value, $order->status->value, null,
            $review ? 'order.held_for_review' : 'order.service_completed', ['reason' => $reason]);
    }

    /** Scheduler: releases every order whose dispute window has passed. */
    public function releaseDue(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $released = 0;
        Order::query()
            ->whereIn('status', [OrderStatus::Paid->value, OrderStatus::PartiallyRefunded->value])
            ->whereNotNull('service_completed_at')->whereNull('earnings_released_at')->where('review_required', false)
            ->orderBy('service_completed_at')->limit(500)->get()
            ->each(function (Order $order) use ($now, &$released): void {
                $days = (int) $this->settings->get('settlement.dispute_window_days', null, 3);
                if ($order->service_completed_at === null || CarbonImmutable::instance($order->service_completed_at)->addDays($days)->greaterThan($now)) {
                    return;
                }
                $this->release($order, null);
                $released++;
            });

        return $released;
    }

    /** Finance releases an order that was held for review (e.g. a session ended for safety reasons). */
    public function releaseReviewed(Order $order, string $actorId): void
    {
        if (! $order->review_required || $order->earnings_released_at !== null) {
            throw new DomainProblem('invalid-transition', __('payment.invalid_transition'), 409);
        }
        $this->release($order, $actorId);
    }

    private function release(Order $order, ?string $actorId): void
    {
        DB::transaction(function () use ($order, $actorId): void {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->earnings_released_at !== null) {
                return;
            }
            $remaining = $locked->professional_amount_minor - (int) $locked->refunds()->sum('professional_part_minor');
            if ($remaining > 0) {
                $this->ledger->post(new JournalRequest('earnings_released', 'order', $locked->id, $locked->currency, [
                    JournalLine::debit(A::ProfessionalPending, $remaining, $locked->professional_id),
                    JournalLine::credit(A::ProfessionalAvailable, $remaining, $locked->professional_id),
                ], 'release:'.$locked->id, $actorId));
            }
            $locked->forceFill(['earnings_released_at' => now(), 'review_required' => false])->save();
            $this->history->record('order', $locked->id, $locked->status->value, $locked->status->value, $actorId, 'order.earnings_released', ['amount_minor' => max(0, $remaining)]);
        });
    }

    /** @return array{pending: int, available: int, reserved: int} */
    public function balances(string $professionalId, string $currency): array
    {
        return [
            'pending' => $this->ledger->balance(A::ProfessionalPending, $currency, $professionalId),
            'available' => $this->ledger->balance(A::ProfessionalAvailable, $currency, $professionalId),
            'reserved' => $this->ledger->balance(A::ProfessionalReserved, $currency, $professionalId),
        ];
    }
}
