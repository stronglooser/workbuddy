<?php

namespace App\Account;

use App\Models\Absence;
use App\Models\ShiftType;
use App\Models\User;
use App\Regulations\Rulebook;
use App\Schedule\Holiday;
use App\Schedule\Holidays;
use App\Schedule\Schedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Das Jahresarbeitszeitkonto eines Kalenderjahres: Was wurde gebucht, was
 * ist geplant, was fehlt bis zur geschuldeten Jahresarbeitszeit.
 */
final class YearAccount
{
    /** @var list<Entry> */
    public readonly array $entries;

    /** @var array<string, Holiday> */
    public readonly array $holidays;

    /** @var Collection<int, Absence> Abwesenheiten, die das Jahr berühren */
    public readonly Collection $absences;

    /** @var array<int, int> gezählte Schichten oder Tage je Abwesenheit in diesem Jahr */
    public readonly array $units;

    private ?Forecast $forecast = null;

    private function __construct(
        public readonly int $year,
        public readonly CarbonImmutable $today,
        public readonly Rulebook $rules,
        private readonly Schedule $schedule,
        private readonly User $user,
    ) {
        $from = CarbonImmutable::create($year, 1, 1);
        $to = CarbonImmutable::create($year, 12, 31);

        $this->holidays = Holidays::forYear(
            $year,
            $rules->state(),
            config('workbuddy.defaults.special_days'),
            $rules->int('holiday_last_weekday'),
        );

        $this->absences = $user->absences()
            ->counting()
            ->whereDate('starts_on', '<=', $to->format('Y-m-d'))
            ->whereDate('ends_on', '>=', $from->format('Y-m-d'))
            ->orderBy('starts_on')
            ->get();

        $entries = [];
        $worked = [];

        foreach ($schedule->activeShifts($from, $to) as $shift) {
            $key = $shift->date->format('Y-m-d');
            $full = $shift->minutes() >= 1440;
            $worked[$key] = ($worked[$key] ?? false) || $full;
            $entries[] = new Entry(
                $shift->date,
                'shift',
                $shift->type->name,
                $shift->credited(),
                $shift->type->account,
                // Verfügerdienste zählen nicht zu den Schichten des Monats.
                $shift->credited() >= $rules->minutes('day_duty_hours') && ! str_starts_with((string) $shift->type->key, 'verfueger') ? 1 : 0,
            );
        }

        foreach ($this->holidays as $key => $holiday) {
            if (! $holiday->credited) {
                continue;
            }

            $entries[] = new Entry($holiday->date, 'holiday', $holiday->name, $rules->minutes('holiday_credit_hours'));

            if (($worked[$key] ?? false) && $rules->minutes('holiday_worked_extra_hours') > 0) {
                $entries[] = new Entry($holiday->date, 'holiday_work', $holiday->name, $rules->minutes('holiday_worked_extra_hours'));
            }
        }

        $units = [];

        foreach ($this->absences as $absence) {
            $dates = array_filter(
                self::countedDates($schedule, $absence),
                fn (CarbonImmutable $date) => $date->year === $year,
            );
            $units[$absence->id] = count($dates);

            $kind = match ($absence->type) {
                'urlaub' => 'vacation',
                'krank' => 'sick',
                'fortbildung' => 'course',
                default => null,
            };

            if ($kind === null) {
                continue;
            }

            $each = $rules->minutes($absence->countsDays() ? 'day_duty_hours' : 'shift_credit_hours');

            foreach ($dates as $date) {
                $entries[] = new Entry($date, $kind, $absence->label(), $each, shifts: 1);
            }
        }

        usort($entries, fn (Entry $a, Entry $b) => $a->date <=> $b->date);

        $this->entries = $entries;
        $this->units = $units;
    }

    public static function for(User $user, int $year, ?CarbonImmutable $today = null): self
    {
        return new self($year, ($today ?? CarbonImmutable::today())->startOfDay(), Rulebook::for($user), Schedule::for($user), $user);
    }

    /**
     * Die Tage, an denen eine Abwesenheit zählt. Urlaub und Krankheit: jede
     * Schicht des Jahresplans im Zeitraum. Lehrgang: jeder Tag. Ist an der
     * Abwesenheit eine eigene Zahl eingetragen, gilt sie ab dem ersten Tag.
     *
     * @return list<CarbonImmutable>
     */
    public static function countedDates(Schedule $schedule, Absence $absence): array
    {
        if (! $absence->countsShifts() && ! $absence->countsDays()) {
            return [];
        }

        $dates = [];

        foreach ($schedule->days($absence->starts_on, $absence->ends_on) as $day) {
            if (! $day->absence?->is($absence)) {
                continue;
            }

            if ($absence->countsDays()) {
                $dates[] = $day->date;

                continue;
            }

            if ($schedule->planShiftOn($day->date) !== null) {
                $dates[] = $day->date;
            }
        }

        if ($absence->units === null) {
            return $dates;
        }

        // Eigene Zahl: zuerst die berechneten Tage, der Rest auf den letzten Tag des Zeitraums.
        $dates = array_slice($dates, 0, $absence->units);

        while (count($dates) < $absence->units) {
            $dates[] = $absence->ends_on;
        }

        return $dates;
    }

    public function target(): int
    {
        return $this->rules->annualTargetMinutes();
    }

    /** Gebucht bis einschließlich heute. */
    public function done(string $account = ShiftType::ACCOUNT_YEAR): int
    {
        return $this->sum(fn (Entry $e) => $e->account === $account && $e->date->lte($this->today));
    }

    /** Eingetragen für die Zeit nach heute. */
    public function planned(string $account = ShiftType::ACCOUNT_YEAR): int
    {
        return $this->sum(fn (Entry $e) => $e->account === $account && $e->date->gt($this->today));
    }

    /** Was nach allen Einträgen des Jahres noch fehlt; negativ: über dem Soll. */
    public function remaining(): int
    {
        return $this->target() - $this->done() - $this->planned();
    }

    /**
     * Letzter Monat, für den der Stand zählt: der laufende Monat, oder ein
     * späterer, wenn dort schon Dienste eingetragen sind (Monatsplan liegt vor).
     * 0: das Jahr hat noch nicht begonnen, 12: es ist vorbei.
     */
    public function plannedThroughMonth(): int
    {
        if ($this->today->year !== $this->year) {
            return $this->today->year > $this->year ? 12 : 0;
        }

        $month = $this->today->month;

        foreach ($this->entries as $entry) {
            if ($entry->kind === 'shift' && $entry->account === ShiftType::ACCOUNT_YEAR) {
                $month = max($month, $entry->date->month);
            }
        }

        return $month;
    }

    /**
     * Stunden, die in jedem noch nicht geplanten Monat im Schnitt gebucht
     * werden müssen (Urlaub und Feiertage eingerechnet), um das Jahressoll zu
     * erreichen. null: kein Monat mehr offen.
     */
    public function neededPerMonth(): ?int
    {
        $through = $this->plannedThroughMonth();

        if ($through >= 12) {
            return null;
        }

        $booked = $this->sum(fn (Entry $e) => $e->account === ShiftType::ACCOUNT_YEAR && $e->date->month <= $through);

        return (int) ceil(($this->target() - $booked) / (12 - $through));
    }

    /** Phase nach dem Ampelmodell: gruen, gelb oder rot. */
    public function ampel(): string
    {
        $needed = $this->neededPerMonth();
        $share = $this->rules->number('part_time_percent') / 100;

        return match (true) {
            $needed === null => $this->remaining() <= 0 ? 'gruen' : 'rot',
            $needed <= $this->rules->minutes('ampel_green_hours') * $share => 'gruen',
            $needed <= $this->rules->minutes('ampel_yellow_hours') * $share => 'gelb',
            default => 'rot',
        };
    }

    /** Saldo zum Jahresende nach allen Einträgen: Jahreskonto gegen Soll, plus Freiwilligendienst-Konto. */
    public function yearEndBalance(): int
    {
        return -$this->remaining() + $this->done(ShiftType::ACCOUNT_VOLUNTARY) + $this->planned(ShiftType::ACCOUNT_VOLUNTARY);
    }

    /** Hochrechnung zum Jahresende, die auch die Monate ohne Dienstplan schätzt. */
    public function forecast(): Forecast
    {
        return $this->forecast ??= new Forecast($this, $this->schedule, $this->user);
    }

    /** Anteil eines Plus zum Jahresende, der ins Überstundenkonto geht. */
    public function overtimeTransfer(): int
    {
        return (int) floor(max(0, $this->yearEndBalance()) * $this->rules->number('overtime_transfer_percent') / 100);
    }

    /** Minuten als Schichten, auf eine Stelle gerundet. */
    public function inShifts(int $minutes): float
    {
        $shift = $this->rules->minutes('shift_credit_hours');

        return $shift > 0 ? round($minutes / $shift, 1) : 0.0;
    }

    /** @return array<string, int> Minuten je Art auf dem Jahreskonto, nur Arten mit Buchung */
    public function byKind(): array
    {
        $kinds = [];

        foreach (array_keys(Entry::KINDS) as $kind) {
            $minutes = $this->sum(fn (Entry $e) => $e->account === ShiftType::ACCOUNT_YEAR && $e->kind === $kind);

            if ($minutes > 0) {
                $kinds[$kind] = $minutes;
            }
        }

        return $kinds;
    }

    /**
     * @return array<int, array{shifts: int, minutes: int, flag: ?string}> je Monat; flag: over, council, under
     */
    public function months(): array
    {
        $months = [];

        for ($month = 1; $month <= 12; $month++) {
            $months[$month] = ['shifts' => 0, 'minutes' => 0, 'flag' => null];
        }

        foreach ($this->entries as $entry) {
            if ($entry->account === ShiftType::ACCOUNT_YEAR) {
                $months[$entry->date->month]['shifts'] += $entry->shifts;
                $months[$entry->date->month]['minutes'] += $entry->minutes;
            }
        }

        foreach ($months as $month => $data) {
            $past = CarbonImmutable::create($this->year, $month, 1)->endOfMonth()->lt($this->today);

            $months[$month]['flag'] = match (true) {
                $data['shifts'] > $this->rules->int('month_max_shifts_council') => 'over',
                $data['shifts'] > $this->rules->int('month_max_shifts') => 'council',
                $past && $data['shifts'] > 0 && $data['shifts'] < $this->rules->int('month_min_shifts') => 'under',
                default => null,
            };
        }

        return $months;
    }

    public function vacationUsed(): int
    {
        return $this->unitsOf('urlaub');
    }

    public function buDaysUsed(): int
    {
        return $this->calendarDaysOf('bu');
    }

    public function lockDaysUsed(): int
    {
        return $this->calendarDaysOf('sperrtag');
    }

    /**
     * Hinweise, wo die Einträge des Jahres nicht zu den Regeln passen.
     *
     * @return list<string>
     */
    public function notes(): array
    {
        $rules = $this->rules;
        $notes = [];

        if ($this->vacationUsed() > $rules->int('vacation_shifts')) {
            $notes[] = "Urlaub: {$this->vacationUsed()} Schichten eingetragen, dir stehen {$rules->int('vacation_shifts')} zu.";
        }

        if ($this->buDaysUsed() > $rules->int('bu_days')) {
            $notes[] = "BU-Tage: {$this->buDaysUsed()} Tage eingetragen, möglich sind {$rules->int('bu_days')} im Jahr.";
        }

        if ($this->lockDaysUsed() > $rules->int('lock_days')) {
            $notes[] = "Sperrtage: {$this->lockDaysUsed()} eingetragen, dir stehen {$rules->int('lock_days')} zu.";
        }

        foreach ($this->absences as $absence) {
            $when = $absence->starts_on->isoFormat('D.M.');

            if ($absence->type === 'urlaub' && $absence->starts_on->year === $this->year) {
                $units = count(self::countedDates($this->schedule, $absence));

                if ($absence->units === null && $this->schedule->planRuleOn($absence->ends_on)?->isProvisionalOn($absence->ends_on)) {
                    $notes[] = "Urlaub ab {$when}: Die Schichten sind vorläufig gezählt, der Jahresplan ist für diese Zeit noch nicht abgeglichen.";
                }

                // Getrennt eingetragene Zeiträume, die aneinander anschließen, sind ein Block.
                foreach ($this->absences as $other) {
                    if ($other->type === 'urlaub' && ! $other->is($absence) && ($other->ends_on->addDay()->equalTo($absence->starts_on) || $other->starts_on->subDay()->equalTo($absence->ends_on))) {
                        $units += count(self::countedDates($this->schedule, $other));
                    }
                }

                if ($units > 0 && $units < $rules->int('vacation_block_min_shifts')) {
                    $notes[] = "Urlaub ab {$when}: nur {$units} ".($units === 1 ? 'Schicht' : 'Schichten').", Urlaub gibt es in Blöcken ab {$rules->int('vacation_block_min_shifts')} Schichten.";
                }

                foreach ($this->schedule->day($absence->starts_on->subDay())->activeShifts() as $shift) {
                    if ($shift->endsAt->gt($absence->starts_on->startOfDay())) {
                        $notes[] = "Urlaub ab {$when}: Am Vortag steht ein Dienst, der in den ersten Urlaubstag hineinreicht.";
                        break;
                    }
                }
            }

            if ($absence->type === 'bu' && $absence->starts_on->year === $this->year) {
                if ($absence->calendarDays() > $rules->int('bu_days_in_row')) {
                    $notes[] = "BU-Tage ab {$when}: {$absence->calendarDays()} Tage am Stück, möglich sind {$rules->int('bu_days_in_row')}.";
                }

                if (! $this->touchesVacation($absence)) {
                    $notes[] = "BU-Tage ab {$when}: BU-Tage gibt es nur direkt vor oder nach einem Urlaub.";
                }
            }
        }

        foreach ($this->months() as $month => $data) {
            $name = CarbonImmutable::create($this->year, $month, 1)->isoFormat('MMMM');

            if ($data['flag'] === 'over') {
                $notes[] = "{$name}: {$data['shifts']} Schichten, das sind mehr als die {$rules->int('month_max_shifts_council')} mit Zustimmung des Betriebsrats.";
            } elseif ($data['flag'] === 'council') {
                $notes[] = "{$name}: {$data['shifts']} Schichten, mehr als {$rules->int('month_max_shifts')} gehen nur mit Zustimmung des Betriebsrats.";
            }
        }

        return $notes;
    }

    private function touchesVacation(Absence $bu): bool
    {
        $before = $bu->starts_on->subDay();
        $after = $bu->ends_on->addDay();

        return $this->absences->contains(
            fn (Absence $a) => $a->type === 'urlaub' && ($a->covers($before) || $a->covers($after)),
        ) || ($before->year < $this->year || $after->year > $this->year);
    }

    private function unitsOf(string $type): int
    {
        return $this->absences->where('type', $type)->sum(fn (Absence $a) => $this->units[$a->id] ?? 0);
    }

    private function calendarDaysOf(string $type): int
    {
        $from = CarbonImmutable::create($this->year, 1, 1);
        $to = CarbonImmutable::create($this->year, 12, 31);

        return $this->absences->where('type', $type)->sum(function (Absence $a) use ($from, $to) {
            $start = $a->starts_on->max($from);
            $end = $a->ends_on->min($to);

            return (int) round($start->diffInDays($end)) + 1;
        });
    }

    private function sum(callable $filter): int
    {
        return array_sum(array_map(fn (Entry $e) => $e->minutes, array_filter($this->entries, $filter)));
    }
}
