<?php

declare(strict_types=1);

namespace App\Modules\Payment\Console;

use App\Modules\Payment\Application\Reconciliation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

final class ReconcileCommand extends Command
{
    protected $signature = 'payments:reconcile';

    protected $description = 'Check payments, refunds and withdrawals against the ledger; exits non-zero on any difference.';

    public function handle(Reconciliation $reconciliation): int
    {
        $issues = $reconciliation->run();
        foreach ($issues as $i) {
            $this->line("{$i['check']}\t{$i['subject']}\t{$i['detail']}");
        }
        if ($issues !== []) {
            Log::warning('payments.reconciliation_differences', ['count' => count($issues)]);
            $this->error(count($issues).' difference(s).');

            return self::FAILURE;
        }
        $this->info('No differences.');

        return self::SUCCESS;
    }
}
