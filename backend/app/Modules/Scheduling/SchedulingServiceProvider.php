<?php

declare(strict_types=1);

namespace App\Modules\Scheduling;

use App\Modules\Scheduling\Contracts\SlotFinder;
use App\Modules\Scheduling\Infrastructure\RuleBasedSlotFinder;
use App\Shared\Support\ModuleServiceProvider;

final class SchedulingServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SlotFinder::class, RuleBasedSlotFinder::class);
    }
}
