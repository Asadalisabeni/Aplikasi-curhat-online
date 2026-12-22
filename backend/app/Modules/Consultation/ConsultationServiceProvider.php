<?php

declare(strict_types=1);

namespace App\Modules\Consultation;

use App\Modules\Consultation\Application\ConsultationRoom;
use App\Modules\Consultation\Contracts\SessionDirectory;
use App\Modules\Consultation\Infrastructure\EloquentSessionDirectory;
use App\Modules\Consultation\Infrastructure\Rtc\LiveKitProvider;
use App\Modules\Consultation\Infrastructure\Rtc\RtcProvider;
use App\Shared\Support\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Broadcast;

final class ConsultationServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->bind(LiveKitProvider::class, fn () => new LiveKitProvider(
            config('consultation.livekit.url'),
            config('consultation.livekit.api_key'),
            config('consultation.livekit.api_secret'),
        ));
        $this->app->bind(RtcProvider::class, LiveKitProvider::class);
        $this->app->bind(SessionDirectory::class, EloquentSessionDirectory::class);
    }

    protected function bootModule(): void
    {
        // Private channel: only the two participants of the session may subscribe.
        Broadcast::channel('consultation.{sessionId}', function ($user, string $sessionId): bool {
            $session = app(SessionDirectory::class)->find($sessionId);

            return $session !== null && $session->isParticipant((string) $user->getAuthIdentifier());
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => app(ConsultationRoom::class)->closeElapsed())
                ->everyFiveMinutes()->name('consultation:close-elapsed')->withoutOverlapping();
        });
    }
}
