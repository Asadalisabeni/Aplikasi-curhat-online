<?php

declare(strict_types=1);

namespace App\Modules\Booking;

use App\Modules\Booking\Application\AppointmentBooking;
use App\Modules\Booking\Application\AppointmentReminders;
use App\Modules\Booking\Console\ConfirmForTestingCommand;
use App\Modules\Booking\Contracts\AppointmentDirectory;
use App\Modules\Booking\Infrastructure\AppointmentBusyTime;
use App\Modules\Booking\Infrastructure\BookingPersonalData;
use App\Modules\Booking\Infrastructure\EloquentAppointmentDirectory;
use App\Modules\Booking\Models\Appointment;
use App\Modules\Booking\Policies\AppointmentPolicy;
use App\Modules\Scheduling\Contracts\BusyTimeProvider;
use App\Shared\Privacy\PersonalDataContributor;
use App\Shared\Support\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;

final class BookingServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->bind(BusyTimeProvider::class, AppointmentBusyTime::class);
        $this->app->bind(AppointmentDirectory::class, EloquentAppointmentDirectory::class);
    }

    protected function bootModule(): void
    {
        $this->app->tag([BookingPersonalData::class], PersonalDataContributor::TAG);
        Gate::policy(Appointment::class, AppointmentPolicy::class);

        if ($this->app->runningInConsole()) {
            $this->commands([ConfirmForTestingCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => app(AppointmentBooking::class)->expireStaleHolds())
                ->everyMinute()->name('booking:expire-holds')->withoutOverlapping();
            $schedule->call(fn () => app(AppointmentReminders::class)->send())
                ->everyMinute()->name('booking:reminders')->withoutOverlapping();
        });
    }
}
