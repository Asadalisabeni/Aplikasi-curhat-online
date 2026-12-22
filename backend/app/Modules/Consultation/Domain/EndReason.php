<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Domain;

enum EndReason: string
{
    case Completed = 'completed';
    case ClientNoShow = 'client_no_show';
    /** Ended because of a safety concern: no penalty for the client (SAF-09, Phase 6). */
    case Safety = 'safety';
    /** Professional ends a session with an abusive client (SAF-11). */
    case Abuse = 'abuse';
    case TimeElapsed = 'time_elapsed';
}
