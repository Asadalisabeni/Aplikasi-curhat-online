<?php

declare(strict_types=1);

namespace App\Modules\Booking;

use App\Modules\Booking\Application\AppointmentBooking;
use App\Modules\Booking\Console\ConfirmForTestingCommand;
use App\Modules\Booking\Contracts\AppointmentDirectory;
use App\Modules\Booking\Infrastructure\AppointmentBusyTime;
use App\Modules\Booking\Infrastructure\EloquentAppointmentDirectory;
use App\Modules\Scheduling\Contracts\BusyTimeProvider;
use App\Shared\Support\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;

final class BookingServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->bind(BusyTimeProvider::class, AppointmentBusyTime::class);
        $this->app->bind(AppointmentDirectory::class, EloquentAppointmentDirectory::class);
    }

    protected function bootModule(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ConfirmForTestingCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => app(AppointmentBooking::class)->expireStaleHolds())
                ->everyMinute()->name('booking:expire-holds')->withoutOverlapping();
        });
    }
}
