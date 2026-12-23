<?php

declare(strict_types=1);

namespace App\Modules\Payment;

use App\Modules\Booking\Contracts\AppointmentCancelled;
use App\Modules\Booking\Contracts\AppointmentCompleted;
use App\Modules\Payment\Application\Earnings;
use App\Modules\Payment\Application\PaymentProcessor;
use App\Modules\Payment\Application\Refunds;
use App\Modules\Payment\Console\ReconcileCommand;
use App\Modules\Payment\Console\SimulatePaymentCommand;
use App\Modules\Payment\Infrastructure\Gateway\FakeGateway;
use App\Modules\Payment\Infrastructure\Gateway\PaymentGateway;
use App\Modules\Payment\Infrastructure\Gateway\XenditGateway;
use App\Modules\Payment\Infrastructure\PaymentPersonalData;
use App\Modules\Payment\Listeners\ApplyRefundPolicy;
use App\Modules\Payment\Listeners\RecordServiceCompletion;
use App\Modules\Payment\Models\CommissionRule;
use App\Modules\Payment\Models\Order;
use App\Modules\Payment\Models\Refund;
use App\Modules\Payment\Models\Settlement;
use App\Modules\Payment\Models\WithdrawalRequest;
use App\Modules\Payment\Policies\CommissionRulePolicy;
use App\Modules\Payment\Policies\FinancePolicy;
use App\Shared\Outbox\OutboxHandlers;
use App\Shared\Privacy\PersonalDataContributor;
use App\Shared\Support\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

final class PaymentServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PaymentGateway::class, function ($app): PaymentGateway {
            $name = (string) config('payments.gateway');
            if ($name === 'fake') {
                if ($app->environment('production')) {
                    throw new RuntimeException('The fake payment gateway cannot be used in production.');
                }

                return new FakeGateway;
            }
            if ($name === 'xendit') {
                return new XenditGateway(
                    (string) config('payments.xendit.base_url'),
                    config('payments.xendit.secret_key'),
                    config('payments.xendit.webhook_token'),
                    (string) config('payments.xendit.refund_api_version'),
                    (int) config('payments.xendit.timeout_seconds', 15),
                );
            }

            throw new RuntimeException("Unknown payment gateway [{$name}].");
        });
    }

    protected function bootModule(): void
    {
        $this->app->tag([PaymentPersonalData::class], PersonalDataContributor::TAG);
        foreach ([Order::class, Refund::class, WithdrawalRequest::class, Settlement::class] as $model) {
            Gate::policy($model, FinancePolicy::class);
        }
        Gate::policy(CommissionRule::class, CommissionRulePolicy::class);

        Event::listen(AppointmentCancelled::class, ApplyRefundPolicy::class);
        Event::listen(AppointmentCompleted::class, RecordServiceCompletion::class);

        $this->callAfterResolving(OutboxHandlers::class, function (OutboxHandlers $handlers): void {
            $handlers->register(Refunds::OUTBOX_TYPE, fn (array $payload) => app(Refunds::class)->execute((string) $payload['refund_id']));
        });

        if ($this->app->runningInConsole()) {
            $this->commands([SimulatePaymentCommand::class, ReconcileCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => app(PaymentProcessor::class)->syncStale())->everyFiveMinutes()->name('payments:sync-stale')->withoutOverlapping();
            $schedule->call(fn () => app(Earnings::class)->releaseDue())->hourly()->name('payments:release-earnings')->withoutOverlapping();
            $schedule->command('payments:reconcile')->dailyAt('01:00')->withoutOverlapping();
        });
    }
}
