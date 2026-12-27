<?php

namespace App\Account;

use App\Models\Absence;
use App\Models\User;
use App\Schedule\PlannedShift;
use App\Schedule\Schedule;
use Carbon\CarbonImmutable;

/**
 * Arbeitsfahrten eines Kalenderjahres für die Steuererklärung: Wege zwischen
 * Wohnung und Arbeitsstätte aus den Diensten, die stattgefunden haben.
 *
 * Gezählt werden Wege: der Hinweg am Tag des Dienstbeginns, der Rückweg am
 * Tag des Dienstendes. Zwei Wege sind eine Fahrt. Beim 24-Stunden-Dienst
 * liegen beide an verschiedenen Tagen und geben zusammen eine Fahrt; je Tag
 * zählt höchstens ein Hin- und ein Rückweg. Lehrgangstage stehen getrennt,
 * weil sie als Dienstreise anders abgerechnet werden können.
 */
final class CommuteLog
{
    /** @var array<string, CarbonImmutable> Tage mit Hinweg, Schlüssel Y-m-d */
    public readonly array $waysOut;

    /** @var array<string, CarbonImmutable> Tage mit Rückweg, Schlüssel Y-m-d */
    public readonly array $waysBack;

    /** @var array<string, int> Dienste mit Fahrt je Dienstart (Name) */
    public readonly array $byType;

    /** @var list<array{absence: Absence, days: int}> Lehrgänge mit ihren Tagen in diesem Jahr */
    public readonly array $courses;

    /** @var list<PlannedShift> Dienstreisen des Jahres bis heute: ein anderer Weg als zur Arbeit, getrennt ausgewiesen */
    public readonly array $businessTrips;

    private function __construct(
        public readonly int $year,
        public readonly CarbonImmutable $today,
        Schedule $schedule,
        User $user,
    ) {
        $from = CarbonImmutable::create($year, 1, 1);
        $to = CarbonImmutable::create($year, 12, 31);
        $until = $to->min($this->today);

        // Ein paar Tage Vorlauf: Ein Dienst vom Jahresende davor endet erst im neuen Jahr.
        $shifts = $until->lt($from->subDays(4)) ? [] : array_values(array_filter(
            $schedule->activeShifts($from->subDays(4), $until),
            fn (PlannedShift $shift) => $shift->type->commute,
        ));

        usort($shifts, fn (PlannedShift $a, PlannedShift $b) => $a->startsAt <=> $b->startsAt);

        $out = [];
        $back = [];
        $byType = [];
        $end = null;

        foreach ($shifts as $i => $shift) {
            if ($shift->startsAt->year === $year) {
                $byType[$shift->type->name] = ($byType[$shift->type->name] ?? 0) + 1;
            }

            // Schließt der Dienst an den vorigen an, gibt es dazwischen keinen Weg.
            if ($end === null || $shift->startsAt->gt($end)) {
                $out[] = $shift->startsAt->startOfDay();
            }

            $end = $end === null ? $shift->endsAt : $end->max($shift->endsAt);
            $next = $shifts[$i + 1] ?? null;

            if ($next === null || $next->startsAt->gt($end)) {
                $back[] = $end->startOfDay();
            }
        }

        $inYear = function (array $dates) use ($year): array {
            $kept = [];

            foreach ($dates as $date) {
                // Der Rückweg eines noch laufenden Dienstes ist noch nicht gefahren.
                if ($date->year === $year && $date->lte($this->today)) {
                    $kept[$date->format('Y-m-d')] = $date;
                }
            }

            ksort($kept);

            return $kept;
        };

        $this->waysOut = $inYear($out);
        $this->waysBack = $inYear($back);
        arsort($byType);
        $this->byType = $byType;

        $courses = [];

        if ($until->gte($from)) {
            $absences = $user->absences()
                ->counting()
                ->where('type', 'fortbildung')
                ->whereDate('starts_on', '<=', $until->format('Y-m-d'))
                ->whereDate('ends_on', '>=', $from->format('Y-m-d'))
                ->orderBy('starts_on')
                ->get();

            foreach ($absences as $absence) {
                $start = $absence->starts_on->max($from);
                $stop = $absence->ends_on->min($until);
                $courses[] = ['absence' => $absence, 'days' => (int) round($start->diffInDays($stop)) + 1];
            }
        }

        $this->courses = $courses;

        $tripTypes = config('workbuddy.timesheet.kind_types');
        $this->businessTrips = $until->lt($from) ? [] : array_values(array_filter(
            $schedule->activeShifts($from, $until),
            fn (PlannedShift $shift) => $shift->type->key === ($tripTypes['trip'] ?? null),
        ));
    }

    public static function for(User $user, int $year, ?CarbonImmutable $today = null): self
    {
        return new self($year, ($today ?? CarbonImmutable::today())->startOfDay(), Schedule::for($user), $user);
    }

    /** Einzelne Wege im Jahr, hin und zurück zusammen. */
    public function ways(): int
    {
        return count($this->waysOut) + count($this->waysBack);
    }

    /** Fahrten mit Hin- und Rückweg; ein einzelner Weg ist eine halbe Fahrt. */
    public function trips(): float
    {
        return $this->ways() / 2;
    }

    /** Kalendertage, an denen mindestens ein Weg gefahren wurde. */
    public function travelDays(): int
    {
        return count($this->waysOut + $this->waysBack);
    }

    public function courseDays(): int
    {
        return array_sum(array_column($this->courses, 'days'));
    }

    /** @return array<int, float> Fahrten je Monat */
    public function months(): array
    {
        $months = array_fill(1, 12, 0.0);

        foreach ([$this->waysOut, $this->waysBack] as $dates) {
            foreach ($dates as $date) {
                $months[$date->month] += 0.5;
            }
        }

        return $months;
    }

    /** Läuft das Jahr noch? Dann ist die Zahl ein Zwischenstand. */
    public function isRunning(): bool
    {
        return $this->today->year === $this->year && ! ($this->today->month === 12 && $this->today->day === 31);
    }
}
