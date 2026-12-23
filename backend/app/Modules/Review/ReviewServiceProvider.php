<?php

declare(strict_types=1);

namespace App\Modules\Review;

use App\Modules\Review\Contracts\ReviewStats;
use App\Modules\Review\Infrastructure\DatabaseReviewStats;
use App\Modules\Review\Infrastructure\ReviewPersonalData;
use App\Modules\Review\Models\Review;
use App\Modules\Review\Policies\ReviewPolicy;
use App\Shared\Privacy\PersonalDataContributor;
use App\Shared\Support\ModuleServiceProvider;
use Illuminate\Support\Facades\Gate;

final class ReviewServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ReviewStats::class, DatabaseReviewStats::class);
    }

    protected function bootModule(): void
    {
        $this->app->tag([ReviewPersonalData::class], PersonalDataContributor::TAG);
        Gate::policy(Review::class, ReviewPolicy::class);
    }
}
