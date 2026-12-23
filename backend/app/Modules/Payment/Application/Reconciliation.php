<?php

declare(strict_types=1);

namespace App\Modules\Payment\Application;

use App\Modules\Payment\Domain\RefundStatus;
use App\Modules\Payment\Domain\TransactionStatus;
use Illuminate\Support\Facades\DB;

/**
 * Internal reconciliation: operational tables vs the ledger. Each finding is something finance must look at.
 * (Matching against the gateway's settlement report needs the report format from the sandbox; not built yet.)
 */
final class Reconciliation
{
    /** @return list<array{check: string, subject: string, detail: string}> */
    public function run(): array
    {
        $issues = [];

        // 1. Every captured payment has exactly one capture journal for the same amount.
        $paid = DB::table('payment_transactions')->whereIn('status', [TransactionStatus::Paid->value, TransactionStatus::Duplicate->value])->get(['id', 'amount_minor', 'status']);
        foreach ($paid as $t) {
            $key = ($t->status === TransactionStatus::Paid->value ? 'capture:' : 'duplicate:').$t->id;
            $amount = DB::table('ledger_entries')->join('ledger_journals', 'ledger_journals.id', '=', 'ledger_entries.journal_id')
                ->where('ledger_journals.idempotency_key', $key)->sum('ledger_entries.debit_minor');
            if ((int) $amount !== (int) $t->amount_minor) {
                $issues[] = ['check' => 'capture_journal', 'subject' => 'payment:'.$t->id, 'detail' => "ledger {$amount} vs payment {$t->amount_minor}"];
            }
        }

        // 2. Every refund has its obligation journal; finished refunds also have the payout journal.
        foreach (DB::table('refunds')->get(['id', 'status', 'case']) as $r) {
            if ($r->case !== 'duplicate_payment' && ! DB::table('ledger_journals')->where('idempotency_key', 'refund:'.$r->id)->exists()) {
                $issues[] = ['check' => 'refund_journal', 'subject' => 'refund:'.$r->id, 'detail' => 'missing obligation journal'];
            }
            $done = in_array($r->status, [RefundStatus::Succeeded->value, RefundStatus::CompletedManually->value], true);
            if ($done !== DB::table('ledger_journals')->where('idempotency_key', 'refund-paid:'.$r->id)->exists()) {
                $issues[] = ['check' => 'refund_paid_journal', 'subject' => 'refund:'.$r->id, 'detail' => "status {$r->status} does not match the ledger"];
            }
        }

        // 3. The ledger balances as a whole and per journal.
        $totals = DB::table('ledger_entries')->selectRaw('COALESCE(SUM(debit_minor),0) d, COALESCE(SUM(credit_minor),0) c')->first();
        if ((int) ($totals->d ?? 0) !== (int) ($totals->c ?? 0)) {
            $issues[] = ['check' => 'trial_balance', 'subject' => 'ledger', 'detail' => "debits {$totals->d} ≠ credits {$totals->c}"];
        }
        $unbalanced = DB::table('ledger_entries')->select('journal_id')->groupBy('journal_id')
            ->havingRaw('SUM(debit_minor) <> SUM(credit_minor)')->pluck('journal_id');
        foreach ($unbalanced as $j) {
            $issues[] = ['check' => 'journal_balance', 'subject' => 'journal:'.$j, 'detail' => 'unbalanced'];
        }

        // 4. No professional account below zero.
        $negative = DB::table('ledger_entries')->join('ledger_accounts', 'ledger_accounts.id', '=', 'ledger_entries.account_id')
            ->whereNotNull('ledger_accounts.owner_id')->groupBy('ledger_accounts.id', 'ledger_accounts.code', 'ledger_accounts.owner_id')
            ->havingRaw('SUM(credit_minor) - SUM(debit_minor) < 0')->get(['ledger_accounts.code', 'ledger_accounts.owner_id']);
        foreach ($negative as $n) {
            $issues[] = ['check' => 'negative_balance', 'subject' => "account:{$n->code}:{$n->owner_id}", 'detail' => 'below zero'];
        }

        // 5. Withdrawals: each has its reservation; completed ones their payout.
        foreach (DB::table('withdrawal_requests')->get(['id', 'status']) as $w) {
            if (! DB::table('ledger_journals')->where('idempotency_key', 'withdrawal-reserve:'.$w->id)->exists()) {
                $issues[] = ['check' => 'withdrawal_journal', 'subject' => 'withdrawal:'.$w->id, 'detail' => 'missing reservation'];
            }
            if (($w->status === 'completed') !== DB::table('ledger_journals')->where('idempotency_key', 'withdrawal-paid:'.$w->id)->exists()) {
                $issues[] = ['check' => 'withdrawal_paid_journal', 'subject' => 'withdrawal:'.$w->id, 'detail' => "status {$w->status} does not match the ledger"];
            }
        }

        // 6. Payment sessions still "pending" long after they expired (webhook and sync both missed).
        $stale = DB::table('payment_transactions')->where('status', TransactionStatus::Pending->value)->where('expires_at', '<', now()->subHour())->pluck('id');
        foreach ($stale as $id) {
            $issues[] = ['check' => 'stale_pending', 'subject' => 'payment:'.$id, 'detail' => 'pending more than an hour after expiry'];
        }

        return $issues;
    }
}
