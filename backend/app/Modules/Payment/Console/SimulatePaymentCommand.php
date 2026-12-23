<?php

declare(strict_types=1);

namespace App\Modules\Payment\Console;

use App\Modules\Payment\Application\PaymentProcessor;
use App\Modules\Payment\Domain\TransactionStatus;
use App\Modules\Payment\Infrastructure\Gateway\FakeGateway;
use App\Modules\Payment\Models\PaymentTransaction;
use Illuminate\Console\Command;

/** Local/staging aid with the fake gateway: complete or expire the open payment of an appointment. */
final class SimulatePaymentCommand extends Command
{
    protected $signature = 'payments:simulate {appointment} {--expire : Let the payment expire instead of paying}';

    protected $description = 'Simulate the client paying (fake gateway; local, testing and staging only).';

    public function handle(PaymentProcessor $processor): int
    {
        if (! app()->environment(['local', 'testing', 'staging']) || config('payments.gateway') !== 'fake') {
            $this->error('Refused: only with PAYMENT_GATEWAY=fake in local, testing or staging.');

            return self::FAILURE;
        }
        $txn = PaymentTransaction::query()->where('status', TransactionStatus::Pending->value)
            ->whereHas('order', fn ($q) => $q->where('appointment_id', (string) $this->argument('appointment')))
            ->latest()->first();
        if ($txn === null || $txn->gateway_ref === null) {
            $this->error('No open payment for this appointment. Start checkout first.');

            return self::FAILURE;
        }
        $this->option('expire') ? FakeGateway::expire($txn->gateway_ref) : FakeGateway::complete($txn->gateway_ref);
        $txn = $processor->sync($txn);
        $this->info("Payment {$txn->id} is now {$txn->status->value}.");

        return self::SUCCESS;
    }
}
