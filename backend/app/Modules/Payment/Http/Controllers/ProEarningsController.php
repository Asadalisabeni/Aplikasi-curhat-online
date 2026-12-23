<?php

declare(strict_types=1);

namespace App\Modules\Payment\Http\Controllers;

use App\Modules\Payment\Application\Earnings;
use App\Modules\Payment\Application\Withdrawals;
use App\Modules\Payment\Models\Order;
use App\Modules\Payment\Models\PayoutAccount;
use App\Modules\Payment\Models\WithdrawalRequest;
use App\Modules\Professional\Contracts\ProfessionalDirectory;
use App\Modules\Professional\Contracts\ProfessionalSnapshot;
use App\Modules\Settings\Contracts\Settings;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The professional's money: balances from the ledger, per-session earnings, payout account, withdrawals. */
final class ProEarningsController
{
    public function __construct(
        private readonly ProfessionalDirectory $professionals,
        private readonly Earnings $earnings,
        private readonly Withdrawals $withdrawals,
        private readonly Settings $settings,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $pro = $this->pro($request);
        $currency = 'IDR';
        $orders = Order::query()->where('professional_id', $pro->id)->whereNotNull('paid_at')
            ->latest('paid_at')->limit(50)->get()
            ->map(fn (Order $o) => [
                'order_reference' => $o->reference,
                'paid_at' => $o->paid_at?->toIso8601String(),
                'status' => $o->status->value,
                'gross_minor' => $o->gross_minor,
                'commission_bps' => $o->commission_bps,
                'platform_fee_minor' => $o->platform_fee_minor,
                'professional_amount_minor' => $o->professional_amount_minor,
                'refunded_professional_minor' => (int) $o->refunds()->sum('professional_part_minor'),
                'earnings_released_at' => $o->earnings_released_at?->toIso8601String(),
                'held_for_review' => $o->review_required,
            ])->values();

        return new JsonResponse(['data' => [
            'currency' => $currency,
            'balances' => $this->earnings->balances($pro->id, $currency),
            'min_withdrawal_minor' => (int) $this->settings->get('withdrawals.min_minor', $pro->countryCode, 10000000),
            'dispute_window_days' => (int) $this->settings->get('settlement.dispute_window_days', $pro->countryCode, 3),
            'orders' => $orders,
        ]]);
    }

    public function payoutAccount(Request $request): JsonResponse
    {
        $a = PayoutAccount::query()->where('professional_id', $this->pro($request)->id)->first();

        return new JsonResponse(['data' => $a === null ? null : [
            'bank_code' => $a->bank_code, 'account_last4' => $a->account_last4, 'changed_at' => $a->changed_at->toIso8601String(),
        ]]);
    }

    public function savePayoutAccount(Request $request): JsonResponse
    {
        $data = $request->validate([
            'bank_code' => ['required', 'string', 'regex:/^[A-Za-z0-9_]{2,16}$/'],
            'account_number' => ['required', 'string', 'regex:/^[0-9]{6,20}$/'],
            'account_holder_name' => ['required', 'string', 'min:2', 'max:100'],
        ]);
        $a = $this->withdrawals->savePayoutAccount($this->pro($request), $data['bank_code'], $data['account_number'], $data['account_holder_name'], (string) $request->user()?->getAuthIdentifier());

        return new JsonResponse(['data' => ['bank_code' => $a->bank_code, 'account_last4' => $a->account_last4, 'changed_at' => $a->changed_at->toIso8601String()]]);
    }

    public function withdrawals(Request $request): JsonResponse
    {
        $items = WithdrawalRequest::query()->where('professional_id', $this->pro($request)->id)->latest()->limit(50)->get()
            ->map(fn (WithdrawalRequest $w) => $this->presentWithdrawal($w))->values();

        return new JsonResponse(['data' => $items]);
    }

    /** Requires an Idempotency-Key. */
    public function requestWithdrawal(Request $request): JsonResponse
    {
        $data = $request->validate(['amount_minor' => ['required', 'integer', 'min:1']]);
        $w = $this->withdrawals->request($this->pro($request), (int) $data['amount_minor'], 'IDR', (string) $request->user()?->getAuthIdentifier());

        return new JsonResponse(['data' => $this->presentWithdrawal($w)], 201);
    }

    /** @return array<string, mixed> */
    private function presentWithdrawal(WithdrawalRequest $w): array
    {
        return [
            'reference' => $w->reference,
            'status' => $w->status->value,
            'amount_minor' => $w->amount_minor,
            'fee_minor' => $w->fee_minor,
            'currency' => $w->currency,
            'bank_code' => $w->bank_code,
            'account_last4' => $w->account_last4,
            'requested_at' => $w->created_at->toIso8601String(),
            'completed_at' => $w->completed_at?->toIso8601String(),
            'rejection_reason' => $w->rejection_reason,
        ];
    }

    private function pro(Request $request): ProfessionalSnapshot
    {
        return $this->professionals->findByUserId((string) $request->user()?->getAuthIdentifier())
            ?? throw new DomainProblem('not-a-professional', __('professional.not_a_professional'), 404);
    }
}
