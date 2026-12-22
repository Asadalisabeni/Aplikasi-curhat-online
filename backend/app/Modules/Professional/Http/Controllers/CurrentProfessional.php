<?php

declare(strict_types=1);

namespace App\Modules\Professional\Http\Controllers;

use App\Modules\Professional\Models\ProfessionalProfile;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Http\Request;

trait CurrentProfessional
{
    private function profile(Request $request): ProfessionalProfile
    {
        return ProfessionalProfile::query()->where('user_id', $request->user()?->getAuthIdentifier())->first()
            ?? throw new DomainProblem('not-a-professional', __('professional.not_a_professional'), 404);
    }
}
