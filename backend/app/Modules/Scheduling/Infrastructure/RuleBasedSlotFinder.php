<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Infrastructure;

use App\Modules\Scheduling\Contracts\BusyTimeProvider;
use App\Modules\Scheduling\Contracts\SlotFinder;
use App\Modules\Scheduling\Models\AvailabilityException;
use App\Modules\Scheduling\Models\AvailabilityRule;
use App\Modules\Settings\Contracts\Settings;
use Carbon\CarbonImmutable;

final class RuleBasedSlotFinder implements SlotFinder
{
    public const MAX_WINDOW_DAYS = 31;

    public function __construct(private readonly BusyTimeProvider $busy, private readonly Settings $settings) {}

    public function slots(string $professionalId, string $timezone, int $durationMin, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $now = CarbonImmutable::now('UTC');
        $earliest = $now->addMinutes((int) $this->settings->get('booking.min_notice_minutes', null, 120));
        $latest = $now->addDays((int) $this->settings->get('booking.max_advance_days', null, 60));
        $step = max(5, (int) $this->settings->get('booking.slot_step_minutes', null, 30));

        $from = $from->utc()->max($earliest);
        $to = $to->utc()->min($latest)->min($from->addDays(self::MAX_WINDOW_DAYS));
        if ($from >= $to) {
            return [];
        }

        $rules = AvailabilityRule::query()->where('professional_id', $professionalId)->get()->groupBy('weekday');
        if ($rules->isEmpty()) {
            return [];
        }

        $blocked = AvailabilityException::query()->where('professional_id', $professionalId)
            ->where('starts_at', '<', $to->addMinutes($durationMin))->where('ends_at', '>', $from)
            ->get()->map(fn (AvailabilityException $e) => [$e->starts_at->toImmutable()->utc(), $e->ends_at->toImmutable()->utc()])->all();
        $blocked = array_merge($blocked, $this->busy->busyIntervals($professionalId, $from, $to->addMinutes($durationMin)));

        $slots = [];
        // Walk local calendar days so weekly rules follow the professional's time zone (and any DST).
        $day = $from->setTimezone($timezone)->startOfDay();
        $lastDay = $to->setTimezone($timezone)->startOfDay();
        for (; $day <= $lastDay; $day = $day->addDay()) {
            /** @var AvailabilityRule $rule */
            foreach ($rules->get($day->isoWeekday(), collect()) as $rule) {
                $ruleStart = $day->setTimeFromTimeString($rule->start_local);
                $ruleEnd = $day->setTimeFromTimeString($rule->end_local);
                for ($start = $ruleStart; $start->addMinutes($durationMin) <= $ruleEnd; $start = $start->addMinutes($step)) {
                    $utcStart = $start->utc();
                    $utcEnd = $utcStart->addMinutes($durationMin);
                    if ($utcStart < $from || $utcStart >= $to || self::overlapsAny($utcStart, $utcEnd, $blocked)) {
                        continue;
                    }
                    $slots[$utcStart->getTimestamp()] = $utcStart;
                }
            }
        }
        ksort($slots);

        return array_values($slots);
    }

    public function isBookable(string $professionalId, string $timezone, int $durationMin, CarbonImmutable $start): bool
    {
        $start = $start->utc();
        foreach ($this->slots($professionalId, $timezone, $durationMin, $start, $start->addMinute()) as $slot) {
            if ($slot->equalTo($start)) {
                return true;
            }
        }

        return false;
    }

    /** @param list<array{0: CarbonImmutable, 1: CarbonImmutable}> $intervals */
    private static function overlapsAny(CarbonImmutable $start, CarbonImmutable $end, array $intervals): bool
    {
        foreach ($intervals as [$s, $e]) {
            if ($start < $e && $s < $end) {
                return true;
            }
        }

        return false;
    }
}
