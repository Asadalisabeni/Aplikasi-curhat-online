<?php

declare(strict_types=1);

namespace App\Modules\Payment\Application;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Payment\Domain\CommissionRuleStatus;
use App\Modules\Payment\Models\CommissionRule;
use App\Shared\Exceptions\DomainProblem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Configurable commission with four-eyes control: finance proposes, a different person with
 * commission.approve approves. Orders snapshot the rule at checkout, so a change never alters past orders.
 */
final class CommissionRules
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Category-specific rule wins over the country-wide one; latest effective approved rule applies. */
    public function active(string $countryCode, string $categoryCode, ?CarbonImmutable $at = null): ?CommissionRule
    {
        $at ??= CarbonImmutable::now();

        return CommissionRule::query()
            ->where('country_code', $countryCode)->where('status', CommissionRuleStatus::Approved->value)
            ->where('effective_from', '<=', $at)
            ->where(fn ($q) => $q->whereNull('category_code')->orWhere('category_code', $categoryCode))
            ->orderByRaw('CASE WHEN category_code IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('effective_from')->first();
    }

    public function propose(string $countryCode, ?string $categoryCode, int $bps, CarbonImmutable $effectiveFrom, string $reason, string $actorId): CommissionRule
    {
        if ($bps < 0 || $bps > 10000) {
            throw new DomainProblem('validation-failed', __('problems.validation_failed'), 422, errors: ['commission_bps' => [__('payment.bps_range')]]);
        }
        if ($effectiveFrom->isPast()) {
            throw new DomainProblem('validation-failed', __('problems.validation_failed'), 422, errors: ['effective_from' => [__('payment.effective_future')]]);
        }
        $rule = CommissionRule::query()->create([
            'country_code' => strtoupper($countryCode),
            'category_code' => $categoryCode,
            'commission_bps' => $bps,
            'effective_from' => $effectiveFrom,
            'status' => CommissionRuleStatus::Proposed,
            'reason' => $reason,
            'proposed_by' => $actorId,
        ]);
        $this->audit->record('commission_rule.proposed', $actorId, 'commission_rule', $rule->id, ['bps' => $bps, 'country' => $rule->country_code, 'category' => $categoryCode]);

        return $rule;
    }

    public function decide(CommissionRule $rule, string $actorId, bool $approve): CommissionRule
    {
        return DB::transaction(function () use ($rule, $actorId, $approve): CommissionRule {
            $locked = CommissionRule::query()->lockForUpdate()->findOrFail($rule->id);
            if ($locked->status !== CommissionRuleStatus::Proposed) {
                throw new DomainProblem('invalid-transition', __('payment.invalid_transition'), 409);
            }
            if ($locked->proposed_by === $actorId) {
                throw new DomainProblem('four-eyes', __('payment.four_eyes'), 403);
            }
            $locked->forceFill([
                'status' => $approve ? CommissionRuleStatus::Approved : CommissionRuleStatus::Rejected,
                'decided_by' => $actorId,
                'decided_at' => now(),
            ])->save();
            $this->audit->record($approve ? 'commission_rule.approved' : 'commission_rule.rejected', $actorId, 'commission_rule', $locked->id, ['bps' => $locked->commission_bps]);

            return $locked;
        });
    }
}
