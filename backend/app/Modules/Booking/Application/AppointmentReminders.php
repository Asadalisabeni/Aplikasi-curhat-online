<?php

declare(strict_types=1);

namespace App\Modules\Booking\Application;

use App\Modules\Booking\Domain\AppointmentStatus;
use App\Modules\Booking\Models\Appointment;

/**
 * Session reminders (5.7): 24 hours, 1 hour and 10 minutes before the start. Runs every minute; each reminder
 * covers a 15-minute window so a missed run is caught up, and the notifier's dedupe key makes it at-most-once.
 * A booking made inside a window (e.g. 3 hours ahead) gets only the reminders still ahead of it.
 */
final class AppointmentReminders
{
    /** type => minutes before start */
    public const OFFSETS = ['appointment.reminder_24h' => 1440, 'appointment.reminder_1h' => 60, 'appointment.reminder_10m' => 10];

    private const WINDOW_MINUTES = 15;

    public function __construct(private readonly AppointmentBooking $booking) {}

    public function send(): int
    {
        $sent = 0;
        foreach (self::OFFSETS as $type => $minutes) {
            $latest = now()->addMinutes($minutes);
            $earliest = $latest->copy()->subMinutes(min(self::WINDOW_MINUTES, (int) floor($minutes / 2)));
            $due = Appointment::query()->where('status', AppointmentStatus::Confirmed->value)
                ->where('starts_at', '>', $earliest)->where('starts_at', '<=', $latest)
                ->get();
            foreach ($due as $appointment) {
                $this->booking->notifyParticipants($appointment, $type);
                $sent++;
            }
        }

        return $sent;
    }
}
