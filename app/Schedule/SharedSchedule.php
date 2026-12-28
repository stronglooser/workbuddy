<?php

namespace App\Schedule;

use App\Models\User;
use App\Regulations\Rulebook;
use Carbon\CarbonImmutable;

/**
 * Der Kalender, wie ihn der Link für Familie und Freunde zeigt. Mit „nur
 * Geplantes“ fehlen ungeplante Abwesenheiten wie Krankheit, und der Dienst des
 * Tages steht da wie geplant. Dieselbe Regel gilt im Kalender-Abo (`IcsFeed`).
 */
final class SharedSchedule
{
    /** @var array<int, array<string, Holiday>> */
    private array $holidays = [];

    private readonly Schedule $schedule;

    private ?Rulebook $rules = null;

    public function __construct(private readonly User $user, private readonly bool $plannedOnly)
    {
        $this->schedule = Schedule::for($user);
    }

    public static function for(User $user): self
    {
        return new self($user, (bool) $user->family_planned_only);
    }

    /** @return array<string, SharedDay> Tage von $from bis $to, Schlüssel Y-m-d */
    public function days(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $unplanned = $this->plannedOnly ? config('workbuddy.feed_unplanned_absences', []) : [];
        $days = [];

        foreach ($this->schedule->days($from, $to) as $key => $day) {
            $absence = $day->absence;

            if ($absence && in_array($absence->type, $unplanned, true)) {
                $absence = null;
            }

            $shifts = [];
            $possible = [];

            foreach ($day->shifts as $shift) {
                if ($shift->isCancelled() || ($shift->coveredByAbsence && $absence)) {
                    continue;
                }

                if ($shift->isPossible()) {
                    $possible[] = $shift;
                } else {
                    $shifts[] = $shift;
                }
            }

            // Möglich ist ein Tag nur, solange nichts anderes feststeht.
            if ($absence || $shifts !== []) {
                $possible = [];
            }

            $days[$key] = new SharedDay(
                $day->date,
                $shifts,
                $possible,
                $absence?->label(),
                $absence?->type === 'fortbildung',
                $this->holidayOn($day->date),
            );
        }

        return $days;
    }

    /**
     * Die nächsten festen Dienste, die zum Zeitpunkt $now noch nicht beendet sind.
     *
     * @return list<PlannedShift>
     */
    public function upcoming(CarbonImmutable $now, int $limit, int $maxDays = 120): array
    {
        $found = [];
        // Ein Dienst vom Vortag kann noch laufen.
        $from = $now->startOfDay()->subDay();

        foreach ($this->days($from, $from->addDays($maxDays)) as $day) {
            foreach ($day->shifts as $shift) {
                if ($shift->endsAt->gt($now)) {
                    $found[] = $shift;
                }
            }

            if (count($found) >= $limit) {
                break;
            }
        }

        return array_slice($found, 0, $limit);
    }

    private function holidayOn(CarbonImmutable $date): ?string
    {
        $rules = $this->rules ??= Rulebook::for($this->user);

        $this->holidays[$date->year] ??= Holidays::forYear(
            $date->year,
            $rules->state(),
            config('workbuddy.defaults.special_days'),
            $rules->int('holiday_last_weekday'),
        );

        $holiday = $this->holidays[$date->year][$date->format('Y-m-d')] ?? null;

        return $holiday?->legal ? $holiday->name : null;
    }
}
