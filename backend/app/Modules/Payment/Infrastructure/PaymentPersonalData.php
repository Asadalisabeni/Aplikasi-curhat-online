<?php

declare(strict_types=1);

namespace App\Modules\Payment\Infrastructure;

use App\Modules\Payment\Domain\RefundStatus;
use App\Modules\Payment\Models\Order;
use App\Modules\Payment\Models\Refund;
use App\Shared\Privacy\PersonalDataContributor;

/** Orders and refunds are financial records with a legal retention duty: exported, never erased. */
final class PaymentPersonalData implements PersonalDataContributor
{
    public function section(): string
    {
        return 'payments';
    }

    /** @return array<mixed> */
    public function export(string $userId): array
    {
        return Order::query()->where('client_id', $userId)->orderBy('created_at')->get()->map(fn (Order $o) => [
            'reference' => $o->reference, 'appointment_id' => $o->appointment_id, 'amount_minor' => $o->gross_minor + $o->client_fee_minor,
            'refunded_minor' => $o->refunded_minor, 'currency' => $o->currency, 'status' => $o->status->value,
            'paid_at' => $o->paid_at?->toIso8601String(),
        ])->all();
    }

    public function deletionBlockers(string $userId): array
    {
        $openRefund = Refund::query()->whereIn('order_id', Order::query()->where('client_id', $userId)->select('id'))
            ->whereIn('status', [RefundStatus::Pending->value, RefundStatus::Processing->value, RefundStatus::ManualRequired->value])->exists();

        return $openRefund ? [__('identity.blocker_refund')] : [];
    }

    public function erase(string $userId): void {}
}
