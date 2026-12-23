<?php

declare(strict_types=1);

namespace App\Modules\Ledger\Domain;

/** Chart of accounts, docs/04-payments/payment-and-commission.md §5. One account per code, owner and currency. */
enum AccountCode: string
{
    case GatewayClearing = '1100';
    case Bank = '1200';
    case ProfessionalPending = '2100';
    case ProfessionalAvailable = '2110';
    case ProfessionalReserved = '2120';
    case RefundPayable = '2200';
    case TaxPayable = '2300';            // prepared, unused until D-06 (tax) is decided
    case CommissionRevenue = '4100';
    case ClientFeeRevenue = '4200';
    case GatewayFees = '5100';
    case Losses = '5200';

    public function normalSide(): NormalSide
    {
        return match ($this) {
            self::GatewayClearing, self::Bank, self::GatewayFees, self::Losses => NormalSide::Debit,
            default => NormalSide::Credit,
        };
    }

    /** Accounts kept per professional; all others belong to the platform. */
    public function perProfessional(): bool
    {
        return in_array($this, [self::ProfessionalPending, self::ProfessionalAvailable, self::ProfessionalReserved], true);
    }
}
