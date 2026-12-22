<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Contracts;

/** Read access to consultation sessions for the Clinical and Safety modules. */
interface SessionDirectory
{
    public function find(string $sessionId): ?SessionSnapshot;
}
