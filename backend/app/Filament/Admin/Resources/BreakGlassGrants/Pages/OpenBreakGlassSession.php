<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BreakGlassGrants\Pages;

use App\Filament\Admin\Resources\BreakGlassGrants\BreakGlassGrantResource;
use App\Modules\Clinical\Application\BreakGlassRecords;
use App\Modules\Consultation\Application\BreakGlassTranscript;
use App\Modules\Safety\Models\BreakGlassGrant;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;

/**
 * Read-only view of one session's messages and clinical records under an active grant. The owning modules
 * check the grant and audit each load; nothing here is cached or kept in the Livewire state between requests.
 */
final class OpenBreakGlassSession extends Page
{
    use InteractsWithRecord;

    protected static string $resource = BreakGlassGrantResource::class;

    protected string $view = 'filament.admin.break-glass-session';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $grant = $this->getRecord();
        abort_unless($grant instanceof BreakGlassGrant && (auth()->user()?->can('open', $grant) ?? false), 404);
    }

    public function getTitle(): string
    {
        return 'Sesi (break-glass, read-only)';
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        /** @var BreakGlassGrant $grant */
        $grant = $this->getRecord();
        $actor = (string) auth()->id();
        $records = app(BreakGlassRecords::class)->forSession($grant->session_id, $actor);

        return [
            'grant' => $grant,
            'messages' => app(BreakGlassTranscript::class)->messages($grant->session_id, $actor),
            'notes' => $records['notes'],
            'summary' => $records['summary'],
        ];
    }
}
