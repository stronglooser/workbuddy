<?php

namespace App\Schedule;

use App\Models\Absence;
use App\Models\PlanException;
use App\Models\RotationRule;
use App\Models\Shift;
use App\Models\ShiftType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Baut den Kalender eines Benutzers aus Rotationsregeln, gespeicherten
 * Diensten und Abwesenheiten zusammen.
 */
final class Schedule
{
    /** @var Collection<int, RotationRule>|null */
    private ?Collection $rules = null;

    /** @var Collection<int, ShiftType>|null */
    private ?Collection $types = null;

    /** @var Collection<string, PlanException>|null */
    private ?Collection $exceptions = null;

    public function __construct(private readonly User $user) {}

    public static function for(User $user): self
    {
        return new self($user);
    }

    /**
     * @return array<string, Day> Tage von $from bis $to, Schlüssel Y-m-d
     */
    public function days(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $from = $from->startOfDay();
        $to = $to->startOfDay();

        $stored = $this->user->shifts()
            ->whereDate('date', '>=', $from->format('Y-m-d'))
            ->whereDate('date', '<=', $to->format('Y-m-d'))
            ->orderBy('starts_at')
            ->get()
            ->groupBy(fn (Shift $shift) => $shift->date->format('Y-m-d'));

        $absences = $this->user->absences()
            ->counting()
            ->whereDate('starts_on', '<=', $to->format('Y-m-d'))
            ->whereDate('ends_on', '>=', $from->format('Y-m-d'))
            ->orderBy('starts_on')
            ->get();

        $days = [];

        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            $key = $date->format('Y-m-d');
            $absence = $absences->first(fn (Absence $a) => $a->covers($date));
            $days[$key] = new Day($date, $this->shiftsOn($date, $stored->get($key, collect()), $absence), $absence);
        }

        return $days;
    }

    public function day(CarbonImmutable $date): Day
    {
        return $this->days($date, $date)[$date->format('Y-m-d')];
    }

    /**
     * Stattfindende Dienste im Zeitraum, nach Beginn sortiert.
     *
     * @return list<PlannedShift>
     */
    public function activeShifts(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $shifts = [];

        foreach ($this->days($from, $to) as $day) {
            array_push($shifts, ...$day->activeShifts());
        }

        return $shifts;
    }

    /**
     * Die nächsten Dienste, die zum Zeitpunkt $now noch nicht beendet sind.
     *
     * @return list<PlannedShift>
     */
    public function upcoming(CarbonImmutable $now, int $limit = 1, int $maxDays = 400): array
    {
        $found = [];
        // Ein Dienst vom Vortag kann noch laufen.
        $from = $now->startOfDay()->subDay();
        $last = $now->startOfDay()->addDays($maxDays);

        while (count($found) < $limit && $from->lte($last)) {
            $to = $from->addDays(41);

            foreach ($this->activeShifts($from, $to) as $shift) {
                if ($shift->endsAt->gt($now)) {
                    $found[] = $shift;
                }
            }

            $from = $to->addDay();
        }

        return array_slice($found, 0, $limit);
    }

    /**
     * Der mögliche oder feste Dienst nach der Rotationsregel für Dienste. Führt
     * der Benutzer keinen eigenen Jahresplan, ist diese Regel zugleich der
     * Jahresplan, und dessen Ausnahmetage gelten auch hier.
     */
    public function ruleShiftOn(CarbonImmutable $date): ?PlannedShift
    {
        $rule = $this->ruleOn($date);
        $exception = $this->separatePlanOn($date) ? null : $this->exceptionOn($date);

        return $this->shiftFrom($date, $rule, $exception);
    }

    /**
     * Der Dienst, den der fiktive Jahresdienstplan an diesem Tag vorsieht:
     * Muster der Jahresplan-Regel, es sei denn, der Tag ist als Ausnahme hinterlegt.
     * Grundlage für Urlaub und Krankheit.
     */
    public function planShiftOn(CarbonImmutable $date): ?PlannedShift
    {
        return $this->shiftFrom($date, $this->planRuleOn($date), $this->exceptionOn($date));
    }

    /** Die Regel für mögliche Dienste an diesem Tag. */
    public function ruleOn(CarbonImmutable $date): ?RotationRule
    {
        return $this->rules()->first(fn (RotationRule $rule) => ! $rule->isPlan() && $rule->appliesOn($date));
    }

    /** Die Regel des Jahresplans an diesem Tag; ohne eigenen Jahresplan die Regel für Dienste. */
    public function planRuleOn(CarbonImmutable $date): ?RotationRule
    {
        return $this->separatePlanOn($date) ?? $this->ruleOn($date);
    }

    private function separatePlanOn(CarbonImmutable $date): ?RotationRule
    {
        return $this->rules()->first(fn (RotationRule $rule) => $rule->isPlan() && $rule->appliesOn($date));
    }

    private function shiftFrom(CarbonImmutable $date, ?RotationRule $rule, ?PlanException $exception): ?PlannedShift
    {
        $typeId = $exception ? $exception->shift_type_id : $rule?->shiftTypeIdOn($date);
        $type = $typeId ? $this->types()->get($typeId) : null;

        if (! $type) {
            return null;
        }

        [$start, $end] = WallClock::span($date, $type->starts_at, $type->duration_minutes);

        $status = ($rule?->confirm_required ?? true) ? Shift::STATUS_POSSIBLE : Shift::STATUS_PLANNED;

        return new PlannedShift($date, $type, $start, $end, Shift::ORIGIN_RULE, $status, $type->credited_minutes);
    }

    public function exceptionOn(CarbonImmutable $date): ?PlanException
    {
        return $this->exceptions()->get($date->format('Y-m-d'));
    }

    /**
     * @param  Collection<int, Shift>  $stored
     * @return list<PlannedShift>
     */
    private function shiftsOn(CarbonImmutable $date, Collection $stored, ?Absence $absence): array
    {
        $shifts = [];
        $override = $stored->firstWhere('origin', Shift::ORIGIN_RULE);

        if ($override) {
            $shifts[] = $this->fromRecord($override);
        } elseif ($ruleShift = $this->ruleShiftOn($date)) {
            $shifts[] = $ruleShift;
        }

        foreach ($stored as $shift) {
            if ($shift->origin !== Shift::ORIGIN_RULE) {
                $shifts[] = $this->fromRecord($shift);
            }
        }

        $shifts = array_values(array_filter($shifts));

        foreach ($shifts as $shift) {
            // Eine Abwesenheit ersetzt den Regeldienst, nicht den von Hand eingetragenen.
            $shift->coveredByAbsence = $absence !== null && $shift->fromRule();
        }

        usort($shifts, fn (PlannedShift $a, PlannedShift $b) => $a->startsAt <=> $b->startsAt);

        return $shifts;
    }

    private function fromRecord(Shift $shift): ?PlannedShift
    {
        $type = $this->types()->get($shift->shift_type_id);

        if (! $type) {
            return null;
        }

        return new PlannedShift($shift->date, $type, $shift->starts_at, $shift->ends_at, $shift->origin, $shift->status, $shift->credited_minutes, $shift);
    }

    /** @return Collection<int, RotationRule> neueste Regel zuerst */
    private function rules(): Collection
    {
        return $this->rules ??= $this->user->rotationRules()
            ->orderByDesc('valid_from')
            ->orderByDesc('id')
            ->get();
    }

    /** @return Collection<string, PlanException> nach Datum */
    private function exceptions(): Collection
    {
        return $this->exceptions ??= $this->user->planExceptions()->get()
            ->keyBy(fn (PlanException $exception) => $exception->date->format('Y-m-d'));
    }

    /** @return Collection<int, ShiftType> */
    private function types(): Collection
    {
        return $this->types ??= $this->user->shiftTypes()->get()->keyBy('id');
    }
}
