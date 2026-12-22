<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Domain;

enum ParticipantRole: string
{
    case Client = 'client';
    case Professional = 'professional';
}
