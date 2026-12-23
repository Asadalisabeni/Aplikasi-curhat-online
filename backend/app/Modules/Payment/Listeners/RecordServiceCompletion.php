<?php

declare(strict_types=1);

namespace App\Modules\Payment\Listeners;

use App\Modules\Booking\Contracts\AppointmentCompleted;
use App\Modules\Payment\Application\Earnings;

final class RecordServiceCompletion
{
    public function __construct(private readonly Earnings $earnings) {}

    public function handle(AppointmentCompleted $event): void
    {
        $this->earnings->serviceEnded($event->appointment->id, $event->reason ?? 'completed');
    }
}
