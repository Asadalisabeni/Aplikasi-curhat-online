<?php

declare(strict_types=1);

namespace App\Modules\Booking\Console;

use App\Modules\Booking\Application\AppointmentBooking;
use App\Modules\Booking\Models\Appointment;
use Illuminate\Console\Command;

/**
 * Marks an unpaid appointment as confirmed so consultations can be exercised before the payment
 * engine exists (DL-004). Refused outside local / testing / staging.
 */
final class ConfirmForTestingCommand extends Command
{
    protected $signature = 'booking:confirm-for-testing {appointment : Appointment id}';

    protected $description = 'Confirm an appointment without payment (local, testing and staging only)';

    public function handle(AppointmentBooking $booking): int
    {
        if (! app()->environment(['local', 'testing', 'staging'])) {
            $this->error('Refused: this command only runs in local, testing or staging.');

            return self::FAILURE;
        }

        $appointment = Appointment::query()->find((string) $this->argument('appointment'));
        if ($appointment === null) {
            $this->error('Appointment not found.');

            return self::FAILURE;
        }

        $booking->confirmForTesting($appointment);
        $this->info("Appointment {$appointment->id} is now confirmed (no payment was taken).");

        return self::SUCCESS;
    }
}
