<?php

declare(strict_types=1);

namespace App\Modules\Payment\Application;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Ledger\Contracts\JournalLine;
use App\Modules\Ledger\Contracts\JournalRequest;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Ledger\Domain\AccountCode as A;
use App\Modules\Payment\Models\Settlement;
use App\Shared\Exceptions\DomainProblem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Finance records a gateway settlement: gross collected, gateway fees, net received in the bank. */
final class Settlements
{
    public function __construct(private readonly Ledger $ledger, private readonly AuditLogger $audit) {}

    public function record(string $reference, string $currency, int $grossMinor, int $feeMinor, CarbonImmutable $settledOn, string $actorId): Settlement
    {
        if ($grossMinor <= 0 || $feeMinor < 0 || $feeMinor > $grossMinor) {
            throw new DomainProblem('validation-failed', __('problems.validation_failed'), 422);
        }
        if (Settlement::query()->where('reference', $reference)->exists()) {
            throw new DomainProblem('duplicate-settlement', __('payment.duplicate_settlement'), 409);
        }

        return DB::transaction(function () use ($reference, $currency, $grossMinor, $feeMinor, $settledOn, $actorId): Settlement {
            $s = Settlement::query()->create([
                'reference' => $reference, 'currency' => $currency, 'gross_minor' => $grossMinor,
                'fee_minor' => $feeMinor, 'settled_on' => $settledOn->toDateString(), 'recorded_by' => $actorId,
            ]);
            $this->ledger->post(new JournalRequest('gateway_settlement', 'settlement', $s->id, $currency, [
                JournalLine::debit(A::Bank, $grossMinor - $feeMinor),
                JournalLine::debit(A::GatewayFees, $feeMinor),
                JournalLine::credit(A::GatewayClearing, $grossMinor),
            ], 'settlement:'.$s->id, $actorId, 'settlement '.$reference));
            $this->audit->record('settlement.recorded', $actorId, 'settlement', $s->id, ['gross_minor' => $grossMinor, 'fee_minor' => $feeMinor]);

            return $s;
        });
    }
}
