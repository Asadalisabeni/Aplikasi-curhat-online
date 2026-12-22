<?php

declare(strict_types=1);

namespace App\Modules\Professional\Domain;

enum ConsultationMethod: string
{
    case Chat = 'chat';
    case Voice = 'voice';
    case Video = 'video';

    public function featureFlag(): string
    {
        return 'consultation.'.$this->value;
    }
}
