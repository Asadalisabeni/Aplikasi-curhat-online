<?php

declare(strict_types=1);

namespace App\Modules\Ledger\Contracts;

use App\Modules\Ledger\Domain\AccountCode;
use InvalidArgumentException;

final readonly class JournalLine
{
    private function __construct(
        public AccountCode $account,
        public ?string $ownerId,
        public int $debitMinor,
        public int $creditMinor,
    ) {}

    public static function debit(AccountCode $account, int $amountMinor, ?string $ownerId = null): self
    {
        return self::make($account, $ownerId, $amountMinor, 0);
    }

    public static function credit(AccountCode $account, int $amountMinor, ?string $ownerId = null): self
    {
        return self::make($account, $ownerId, 0, $amountMinor);
    }

    private static function make(AccountCode $account, ?string $ownerId, int $debit, int $credit): self
    {
        if ($debit < 0 || $credit < 0) {
            throw new InvalidArgumentException('Journal amounts are never negative; swap the side instead.');
        }
        if ($account->perProfessional() !== ($ownerId !== null)) {
            throw new InvalidArgumentException("Account {$account->value} ".($account->perProfessional() ? 'needs' : 'takes no').' owner.');
        }

        return new self($account, $ownerId, $debit, $credit);
    }

    public function isZero(): bool
    {
        return $this->debitMinor === 0 && $this->creditMinor === 0;
    }
}
