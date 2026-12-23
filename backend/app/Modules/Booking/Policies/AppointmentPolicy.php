<?php

declare(strict_types=1);

namespace App\Modules\Booking\Policies;

use App\Modules\Booking\Models\Appointment;
use App\Modules\Identity\Domain\Permission;
use Illuminate\Contracts\Auth\Access\Authorizable;

/** Staff see booking status and timing (P3 operational data) with bookings.view; nobody edits or deletes. */
final class AppointmentPolicy
{
    public function viewAny(Authorizable $actor): bool
    {
        return $actor->can(Permission::BookingsView->value);
    }

    public function view(Authorizable $actor, Appointment $appointment): bool
    {
        return $actor->can(Permission::BookingsView->value);
    }

    public function create(Authorizable $actor): bool
    {
        return false;
    }

    public function update(Authorizable $actor, Appointment $appointment): bool
    {
        return false;
    }

    public function delete(Authorizable $actor, Appointment $appointment): bool
    {
        return false;
    }

    public function deleteAny(Authorizable $actor): bool
    {
        return false;
    }
}
