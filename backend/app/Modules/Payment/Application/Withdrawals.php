<?php

declare(strict_types=1);

namespace App\Modules\Payment\Application;

use App\Modules\Ledger\Contracts\JournalLine;
use App\Modules\Ledger\Contracts\JournalRequest;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Ledger\Domain\AccountCode as A;
use App\Modules\Notification\Contracts\Notifier;
use App\Modules\Payment\Domain\WithdrawalStatus;
use App\Modules\Payment\Models\PayoutAccount;
use App\Modules\Payment\Models\WithdrawalRequest;
use App\Modules\Professional\Contracts\ProfessionalSnapshot;
use App\Modules\Settings\Contracts\Settings;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Requested → Approved → Completed (or Rejected). Requesting reserves the money (available → reserved) so it
 * cannot be withdrawn twice; completing records the bank transfer. Payouts are manual transfers by finance
 * (ManualPayoutGateway, DL-005). Four-eyes: the person who completes cannot be the one who approved.
 */
final class Withdrawals
{
    public function __construct(private readonly Ledger $ledger, private readonly Settings $settings, private readonly PaymentHistory $history, private readonly Notifier $notifier) {}

    public function savePayoutAccount(ProfessionalSnapshot $pro, string $bankCode, string $accountNumber, string $holderName, string $actorId): PayoutAccount
    {
        $account = PayoutAccount::query()->firstOrNew(['professional_id' => $pro->id]);
        $account->fill([
            'bank_code' => strtoupper($bankCode),
            'account_number' => $accountNumber,
            'account_holder_name' => $holderName,
            'account_last4' => substr($accountNumber, -4),
            'changed_at' => now(),
        ])->save();
        $this->history->record('payout_account', $account->id, null, 'saved', $actorId, 'payout_account.changed', ['bank_code' => $account->bank_code, 'last4' => $account->account_last4]);

        return $account;
    }

    public function request(ProfessionalSnapshot $pro, int $amountMinor, string $currency, string $actorId): WithdrawalRequest
    {
        $min = (int) $this->settings->get('withdrawals.min_minor', $pro->countryCode, 10000000);
        $perDays = (int) $this->settings->get('withdrawals.free_per_days', $pro->countryCode, 7);
        $coolingHours = (int) $this->settings->get('withdrawals.cooling_off_hours', $pro->countryCode, 24);

        return DB::transaction(function () use ($pro, $amountMinor, $currency, $actorId, $min, $perDays, $coolingHours): WithdrawalRequest {
            // Serialise per professional: the balance check below cannot race with another request.
            $this->ledger->lockOwner(A::ProfessionalAvailable, $currency, $pro->id);

            $account = PayoutAccount::query()->where('professional_id', $pro->id)->first()
                ?? throw new DomainProblem('payout-account-missing', __('payment.payout_account_missing'), 409);
            if ($account->changed_at->greaterThan(now()->subHours($coolingHours))) {
                throw new DomainProblem('payout-account-cooling-off', __('payment.cooling_off', ['hours' => $coolingHours]), 409);
            }
            if ($amountMinor < $min) {
                throw new DomainProblem('withdrawal-below-minimum', __('payment.below_minimum'), 422, errors: ['amount_minor' => [__('payment.below_minimum')]]);
            }
            $recent = WithdrawalRequest::query()->where('professional_id', $pro->id)
                ->where('status', '!=', WithdrawalStatus::Rejected->value)
                ->where('created_at', '>', now()->subDays($perDays))->exists();
            if ($recent) {
                // D-17: the fee for an extra withdrawal is undecided, so it is refused rather than charged.
                throw new DomainProblem('withdrawal-limit', __('payment.withdrawal_limit', ['days' => $perDays]), 409);
            }
            $available = $this->ledger->balance(A::ProfessionalAvailable, $currency, $pro->id);
            if ($amountMinor > $available) {
                throw new DomainProblem('insufficient-balance', __('payment.insufficient_balance'), 422, errors: ['amount_minor' => [__('payment.insufficient_balance')]]);
            }

            $w = WithdrawalRequest::query()->create([
                'reference' => 'WD-'.now()->format('Ym').'-'.Str::upper(Str::random(6)),
                'professional_id' => $pro->id,
                'currency' => $currency,
                'amount_minor' => $amountMinor,
                'fee_minor' => 0,
                'status' => WithdrawalStatus::Requested,
                'bank_code' => $account->bank_code,
                'account_number' => $account->account_number,
                'account_holder_name' => $account->account_holder_name,
                'account_last4' => $account->account_last4,
                'requested_by' => $actorId,
            ]);
            $this->ledger->post(new JournalRequest('withdrawal_reserved', 'withdrawal', $w->id, $currency, [
                JournalLine::debit(A::ProfessionalAvailable, $amountMinor, $pro->id),
                JournalLine::credit(A::ProfessionalReserved, $amountMinor, $pro->id),
            ], 'withdrawal-reserve:'.$w->id, $actorId));
            $this->history->record('withdrawal', $w->id, null, WithdrawalStatus::Requested->value, $actorId, 'withdrawal.requested', ['amount_minor' => $amountMinor]);

            return $w;
        });
    }

    public function approve(WithdrawalRequest $w, string $actorId): WithdrawalRequest
    {
        return $this->transition($w, WithdrawalStatus::Requested, WithdrawalStatus::Approved, $actorId, function (WithdrawalRequest $l) use ($actorId): void {
            $l->forceFill(['approved_by' => $actorId, 'approved_at' => now()]);
        });
    }

    public function reject(WithdrawalRequest $w, string $actorId, string $reason): WithdrawalRequest
    {
        return $this->transition($w, null, WithdrawalStatus::Rejected, $actorId, function (WithdrawalRequest $l) use ($actorId, $reason): void {
            $l->forceFill(['rejected_by' => $actorId, 'rejection_reason' => $reason]);
            $this->ledger->post(new JournalRequest('withdrawal_released', 'withdrawal', $l->id, $l->currency, [
                JournalLine::debit(A::ProfessionalReserved, $l->amount_minor, $l->professional_id),
                JournalLine::credit(A::ProfessionalAvailable, $l->amount_minor, $l->professional_id),
            ], 'withdrawal-release:'.$l->id, $actorId, $reason));
        }, $reason);
    }

    /** Finance confirms the bank transfer was made (manual payout), with the bank's reference. */
    public function complete(WithdrawalRequest $w, string $actorId, string $bankReference): WithdrawalRequest
    {
        return $this->transition($w, WithdrawalStatus::Approved, WithdrawalStatus::Completed, $actorId, function (WithdrawalRequest $l) use ($actorId, $bankReference): void {
            if ($l->approved_by === $actorId) {
                throw new DomainProblem('four-eyes', __('payment.four_eyes'), 403);
            }
            $l->forceFill(['completed_by' => $actorId, 'completed_at' => now(), 'bank_reference' => $bankReference]);
            $this->ledger->post(new JournalRequest('withdrawal_paid', 'withdrawal', $l->id, $l->currency, [
                JournalLine::debit(A::ProfessionalReserved, $l->amount_minor, $l->professional_id),
                JournalLine::credit(A::Bank, $l->amount_minor),
            ], 'withdrawal-paid:'.$l->id, $actorId, 'bank ref '.$bankReference));
        });
    }

    /** @param  \Closure(WithdrawalRequest): void  $apply */
    private function transition(WithdrawalRequest $w, ?WithdrawalStatus $from, WithdrawalStatus $to, string $actorId, \Closure $apply, ?string $reason = null): WithdrawalRequest
    {
        return DB::transaction(function () use ($w, $from, $to, $actorId, $apply, $reason): WithdrawalRequest {
            $locked = WithdrawalRequest::query()->lockForUpdate()->findOrFail($w->id);
            $allowed = $from === null
                ? in_array($locked->status, [WithdrawalStatus::Requested, WithdrawalStatus::Approved], true)
                : $locked->status === $from;
            if (! $allowed) {
                throw new DomainProblem('invalid-transition', __('payment.invalid_transition'), 409);
            }
            if ($locked->requested_by === $actorId) {
                throw new DomainProblem('four-eyes', __('payment.four_eyes'), 403);
            }
            $previous = $locked->status->value;
            $apply($locked);
            $locked->status = $to;
            $locked->save();
            if (in_array($to, [WithdrawalStatus::Completed, WithdrawalStatus::Rejected], true)) {
                $this->notifier->notify($locked->requested_by, 'withdrawal.'.$to->value, 'withdrawal:'.$locked->id.':'.$to->value,
                    ['reference' => $locked->reference], ['withdrawal_id' => $locked->id]);
            }
            $this->history->record('withdrawal', $locked->id, $previous, $to->value, $actorId, 'withdrawal.'.$to->value, ['amount_minor' => $locked->amount_minor], $reason);

            return $locked;
        });
    }
}
