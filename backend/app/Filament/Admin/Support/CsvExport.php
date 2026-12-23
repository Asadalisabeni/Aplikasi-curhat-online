<?php

declare(strict_types=1);

namespace App\Filament\Admin\Support;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Identity\Domain\Permission;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV export for the admin panel (DL-006). Callers choose the columns; exports must never contain clinical
 * data, client identities or full account numbers. Every export is audited (who, what, period, row count).
 */
final class CsvExport
{
    public const MAX_ROWS = 50000;

    /**
     * @param  list<string>  $headers
     * @param  Closure(CarbonImmutable $from, CarbonImmutable $until): iterable<array<int, scalar|null>>  $rows  rows for [from, until)
     */
    public static function action(string $dataset, array $headers, Closure $rows, Permission $permission): Action
    {
        return Action::make('export')
            ->label('Ekspor CSV')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->authorize(fn () => auth()->user()?->can($permission->value) ?? false)
            ->modalDescription('Ekspor tidak memuat data klinis, identitas klien, atau nomor rekening lengkap. Setiap ekspor dicatat di audit log.')
            ->schema([
                DatePicker::make('from')->label('Dari tanggal')->required()->default(now()->subDays(30)->toDateString())->native(false),
                DatePicker::make('until')->label('Sampai tanggal')->required()->default(now()->toDateString())->native(false)->afterOrEqual('from'),
            ])
            ->action(function (array $data) use ($dataset, $headers, $rows): StreamedResponse {
                $from = CarbonImmutable::parse((string) $data['from'])->startOfDay();
                $until = CarbonImmutable::parse((string) $data['until'])->addDay()->startOfDay();

                return self::download($dataset, $headers, $rows($from, $until), ['from' => $from->toDateString(), 'until' => $until->subDay()->toDateString()]);
            });
    }

    /**
     * @param  list<string>  $headers
     * @param  iterable<array<int, scalar|null>>  $rows
     * @param  array<string, mixed>  $filters
     */
    public static function download(string $dataset, array $headers, iterable $rows, array $filters = []): StreamedResponse
    {
        $lines = [self::line($headers)];
        $count = 0;
        foreach ($rows as $row) {
            if (++$count > self::MAX_ROWS) {
                break;
            }
            $lines[] = self::line($row);
        }
        $count = min($count, self::MAX_ROWS);
        app(AuditLogger::class)->record('export.generated', (string) auth()->id(), 'export', $dataset, $filters + ['rows' => $count]);

        $name = $dataset.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($lines): void {
            echo "\u{FEFF}".implode("\r\n", $lines)."\r\n"; // BOM so Excel reads UTF-8
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @param  array<int, scalar|null>  $cells */
    public static function line(array $cells): string
    {
        return implode(',', array_map(static function ($cell): string {
            if ($cell === null) {
                return '';
            }
            if (is_bool($cell)) {
                return $cell ? 'true' : 'false';
            }
            if (is_int($cell) || is_float($cell)) {
                return (string) $cell;
            }
            $s = (string) $cell;
            // CSV/formula injection: a text cell must never start a formula in a spreadsheet.
            if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                $s = "'".$s;
            }

            return '"'.str_replace('"', '""', $s).'"';
        }, array_values($cells)));
    }
}
