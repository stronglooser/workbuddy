<?php

namespace App\Planning;

use App\Account\YearAccount;
use App\Models\Absence;
use App\Models\User;
use App\Regulations\Rulebook;
use App\Schedule\Schedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Rechnet aus dem Jahresplan, wie sich Urlaubsschichten und BU-Tage am
 * besten legen lassen, und prüft die eingetragene Urlaubsplanung.
 *
 * Grundlage: Als Urlaub zählen nur die Schichten des Jahresplans im
 * beantragten Zeitraum. Der Zeitraum darf also die freien Tage davor und
 * danach einschließen, nur der Tag direkt nach einem Dienst nicht. BU-Tage
 * hängen am Urlaub und halten weitere Tage frei; fällt eine Planschicht auf
 * einen BU-Tag, kostet das einen Freiwunsch 1 und die Schicht bringt keine Stunden.
 */
final class VacationPlanner
{
    private readonly Schedule $schedule;

    private readonly Rulebook $rules;

    /** @var array<string, bool> Y-m-d => Planschicht an diesem Tag */
    private array $plan = [];

    /** @var array<string, ?CarbonImmutable> gemerkte Nachbarschichten, Schlüssel Richtung und Y-m-d */
    private array $neighbours = [];

    /** @var array<string, ?VacationOption> schon gebaute Vorschläge, Schlüssel erste Schicht, Schichten, BU davor, BU danach */
    private array $built = [];

    /** @var Collection<int, Absence>|null */
    private ?Collection $absences = null;

    public function __construct(private readonly User $user)
    {
        $this->schedule = Schedule::for($user);
        $this->rules = Rulebook::for($user);
    }

    public static function for(User $user): self
    {
        return new self($user);
    }

    public function isPlanDay(CarbonImmutable $date): bool
    {
        return $this->plan[$date->format('Y-m-d')] ??= $this->schedule->planShiftOn($date) !== null;
    }

    /** Ist der Jahresplan für diesen Tag nur aus dem Muster gerechnet und noch nicht abgeglichen? */
    public function provisionalOn(CarbonImmutable $date): bool
    {
        return (bool) $this->schedule->planRuleOn($date)?->isProvisionalOn($date);
    }

    /** @return list<CarbonImmutable> Schichten des Jahresplans im Zeitraum */
    public function planDates(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $dates = [];

        for ($date = $from->startOfDay(); $date->lte($to); $date = $date->addDay()) {
            if ($this->isPlanDay($date)) {
                $dates[] = $date;
            }
        }

        return $dates;
    }

    /**
     * Die besten Blöcke mit genau so vielen Urlaubsschichten, deren erste
     * Schicht im Zeitraum liegt. Je Block bleibt nur, was nicht von einer
     * sparsameren Variante übertroffen wird.
     *
     * @return list<VacationOption> längste freie Zeit zuerst
     */
    public function options(CarbonImmutable $from, CarbonImmutable $to, int $shifts, bool $withBu = true): array
    {
        $options = [];

        foreach ($this->planDates($from, $to) as $first) {
            array_push($options, ...$this->variants($first, $shifts, $withBu));
        }

        usort($options, fn (VacationOption $a, VacationOption $b) => [$b->freeDays(), $a->buDays(), $b->weekendDays(), $a->from]
            <=> [$a->freeDays(), $b->buDays(), $a->weekendDays(), $b->from]);

        return $options;
    }

    /**
     * Die sparsamsten Wege, einen Zeitraum ganz frei zu bekommen: je Zahl an
     * Urlaubsschichten und BU-Tagen die Variante mit der längsten freien Zeit.
     *
     * @return list<VacationOption> wenigste Urlaubsschichten zuerst
     */
    public function cover(CarbonImmutable $from, CarbonImmutable $to, bool $withBu = true): array
    {
        $min = max(1, $this->rules->int('vacation_block_min_shifts'));
        $max = max($min, $this->rules->int('vacation_shifts'));
        $found = [];

        foreach ($this->planDates($from->subDays(45), $to) as $first) {
            for ($shifts = $min; $shifts <= $max; $shifts++) {
                foreach ($this->variants($first, $shifts, $withBu) as $option) {
                    if ($option->freeFrom->gt($from) || $option->freeTo->lt($to)) {
                        continue;
                    }

                    $key = $option->shiftCount().'-'.$option->buDays();

                    if (! isset($found[$key]) || $option->freeDays() > $found[$key]->freeDays()) {
                        $found[$key] = $option;
                    }
                }
            }
        }

        $best = array_filter($found, function (VacationOption $option) use ($found) {
            foreach ($found as $other) {
                if ($other->shiftCount() <= $option->shiftCount() && $other->buDays() <= $option->buDays()
                    && ($other->shiftCount() < $option->shiftCount() || $other->buDays() < $option->buDays())) {
                    return false;
                }
            }

            return true;
        });

        usort($best, fn (VacationOption $a, VacationOption $b) => [$a->shiftCount(), $a->buDays()] <=> [$b->shiftCount(), $b->buDays()]);

        return $best;
    }

    /**
     * Was bringt ein Block je Größe im besten Fall: freie Tage am Stück ohne
     * und mit BU-Tagen.
     *
     * @return array<int, array{plain: ?VacationOption, bu: ?VacationOption}> je Zahl der Urlaubsschichten
     */
    public function bestBySize(int $year, int $upTo = 6): array
    {
        $from = CarbonImmutable::create($year, 1, 1);
        $to = CarbonImmutable::create($year, 12, 31);
        $min = max(1, $this->rules->int('vacation_block_min_shifts'));
        $table = [];

        for ($shifts = $min; $shifts <= max($min, $upTo); $shifts++) {
            $plain = $this->options($from, $to, $shifts, false)[0] ?? null;
            $bu = $this->options($from, $to, $shifts, true)[0] ?? null;

            $table[$shifts] = ['plain' => $plain, 'bu' => $bu && $bu->buDays() > 0 ? $bu : null];
        }

        return $table;
    }

    /**
     * Baut den Vorschlag neu aus seinen Eckdaten, etwa beim Übernehmen.
     */
    public function option(CarbonImmutable $first, int $shifts, int $buBefore, int $buAfter): ?VacationOption
    {
        return $this->isPlanDay($first) ? $this->build($first, $shifts, $buBefore, $buAfter) : null;
    }

    /**
     * Trägt den Vorschlag als geplante Abwesenheiten ein.
     */
    public function apply(VacationOption $option): void
    {
        $create = fn (string $type, CarbonImmutable $from, CarbonImmutable $to) => $this->user->absences()->create([
            'type' => $type,
            'status' => Absence::STATUS_PLANNED,
            'starts_on' => $from,
            'ends_on' => $to,
        ]);

        if ($option->buBefore) {
            $create('bu', ...$option->buBefore);
        }

        $create('urlaub', $option->from, $option->to);

        if ($option->buAfter) {
            $create('bu', ...$option->buAfter);
        }

        $this->absences = null;
        $this->built = [];
    }

    /**
     * Planschichten, die in diesem Monat auf BU-Tage fallen. So viele
     * Freiwünsche 1 sind damit schon verbraucht.
     *
     * @return list<CarbonImmutable>
     */
    public function shiftsBlockedByBu(CarbonImmutable $month): array
    {
        $from = $month->startOfMonth();
        $to = $month->endOfMonth()->startOfDay();

        return array_values(array_filter(
            $this->planDates($from, $to),
            fn (CarbonImmutable $date) => $this->absenceOn($date)?->type === 'bu',
        ));
    }

    /**
     * Die eingetragenen Urlaubsblöcke eines Jahres mit dem, was sich daran
     * noch herausholen lässt.
     *
     * @return list<array{absence: Absence, shifts: int, days: int, freeFrom: CarbonImmutable, freeTo: CarbonImmutable, freeDays: int, bu: int, hints: list<string>}>
     */
    public function blocks(int $year): array
    {
        $blocks = [];
        $min = $this->rules->int('vacation_block_min_shifts');

        foreach ($this->absences() as $absence) {
            if ($absence->type !== 'urlaub' || $absence->starts_on->year !== $year) {
                continue;
            }

            $hints = [];
            $shifts = count(YearAccount::countedDates($this->schedule, $absence));
            $before = $this->lastPlanBefore($absence->starts_on);
            $after = $this->nextPlanAfter($absence->ends_on);

            // Zusammenhängend frei: Urlaub samt angrenzender BU-Tage, davor und danach bis zum nächsten Plandienst.
            [$freeFrom, $freeTo, $bu] = $this->freeAround($absence);

            if ($before && ! $this->absenceOn($before)) {
                $earliest = $before->addDays(2);

                if ($before->addDay()->equalTo($absence->starts_on)) {
                    $hints[] = 'Am Vortag steht laut Jahresplan ein Dienst. Der Urlaub kann frühestens am '.$earliest->isoFormat('D.M.').' beginnen.';
                } elseif ($absence->starts_on->gt($earliest)) {
                    $hints[] = 'Du kannst den Urlaub schon ab '.$earliest->isoFormat('dd, D.M.').' beantragen, ohne eine Schicht mehr zu zahlen. Dann bist du an diesen Tagen sicher nicht verplanbar.';
                }
            }

            if ($after && ! $this->absenceOn($after) && $absence->ends_on->lt($after->subDay())) {
                $hints[] = 'Du kannst den Urlaub bis '.$after->subDay()->isoFormat('dd, D.M.').' beantragen, ohne eine Schicht mehr zu zahlen.';
            }

            if ($shifts > 0 && $shifts < $min) {
                $hints[] = "Nur {$shifts} ".($shifts === 1 ? 'Schicht' : 'Schichten').". Urlaub gibt es in Blöcken ab {$min} Schichten.";
            }

            $blocks[] = [
                'absence' => $absence,
                'shifts' => $shifts,
                'days' => $absence->calendarDays(),
                'freeFrom' => $freeFrom,
                'freeTo' => $freeTo,
                'freeDays' => VacationOption::span($freeFrom, $freeTo),
                'bu' => $bu,
                'hints' => $hints,
            ];
        }

        return $blocks;
    }

    /**
     * Hinweise zur Urlaubsplanung des ganzen Jahres.
     *
     * @return list<string>
     */
    public function yearHints(int $year): array
    {
        $rules = $this->rules;
        $hints = [];
        $blocks = $this->blocks($year);
        $used = array_sum(array_column($blocks, 'shifts'));
        $left = $rules->int('vacation_shifts') - $used;
        $min = $rules->int('vacation_block_min_shifts');
        $long = $rules->int('vacation_long_block_days');

        if ($blocks !== [] && $long > 0 && max(array_column($blocks, 'days')) < $long) {
            $hints[] = "Noch fehlt ein Block von mindestens {$long} Tagen am Stück. Einer im Jahr ist Pflicht.";
        }

        if ($left < 0) {
            $hints[] = 'Du hast '.abs($left).' '.(abs($left) === 1 ? 'Schicht' : 'Schichten').' mehr verplant, als dir zustehen.';
        } elseif ($left > 0 && $left < $min) {
            $hints[] = "Es bleiben {$left} ".($left === 1 ? 'Schicht' : 'Schichten').". Das reicht nicht für einen eigenen Block ab {$min} Schichten. Häng sie an einen bestehenden Block an.";
        }

        // BU-Tage: je Monat ein Block vor oder nach dem Urlaub; beides nur, wenn der Urlaub über den Monatswechsel reicht.
        $buByMonth = [];

        foreach ($this->absences() as $absence) {
            if ($absence->type === 'bu' && $absence->starts_on->year === $year) {
                $buByMonth[$absence->starts_on->format('Y-m')][] = $absence;
            }
        }

        foreach ($buByMonth as $month => $list) {
            if (count($list) > 1) {
                $name = CarbonImmutable::parse($month.'-01')->isoFormat('MMMM');
                $hints[] = "{$name}: ".count($list).' BU-Blöcke. Je Kalendermonat geht nur einer, vor oder nach dem Urlaub.';
            }
        }

        return $hints;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: int} frei von, frei bis, BU-Tage daran */
    private function freeAround(Absence $vacation): array
    {
        $bu = 0;
        $from = $vacation->starts_on;
        $to = $vacation->ends_on;

        for ($guard = 0; $guard < 120; $guard++) {
            $previous = $from->subDay();
            $absence = $this->absenceOn($previous);

            if ($this->isPlanDay($previous) && ! in_array($absence?->type, ['urlaub', 'bu'], true)) {
                break;
            }

            $bu += $absence?->type === 'bu' ? 1 : 0;
            $from = $previous;
        }

        for ($guard = 0; $guard < 120; $guard++) {
            $next = $to->addDay();
            $absence = $this->absenceOn($next);

            if ($this->isPlanDay($next) && ! in_array($absence?->type, ['urlaub', 'bu'], true)) {
                break;
            }

            $bu += $absence?->type === 'bu' ? 1 : 0;
            $to = $next;
        }

        return [$from, $to, $bu];
    }

    /**
     * Alle sinnvollen Varianten für einen Block, der mit dieser Planschicht beginnt.
     *
     * @return list<VacationOption>
     */
    private function variants(CarbonImmutable $first, int $shifts, bool $withBu): array
    {
        $row = $withBu ? max(0, $this->rules->int('bu_days_in_row')) : 0;
        $variants = [];

        for ($before = 0; $before <= $row; $before++) {
            for ($after = 0; $after <= $row; $after++) {
                if ($option = $this->build($first, $shifts, $before, $after)) {
                    $variants[] = $option;
                }
            }
        }

        return array_values(array_filter($variants, function (VacationOption $option) use ($variants) {
            foreach ($variants as $other) {
                if ($other->beats($option)) {
                    return false;
                }
            }

            return true;
        }));
    }

    private function build(CarbonImmutable $first, int $shifts, int $buBefore, int $buAfter): ?VacationOption
    {
        $key = $first->format('Y-m-d')."-{$shifts}-{$buBefore}-{$buAfter}";

        return array_key_exists($key, $this->built)
            ? $this->built[$key]
            : $this->built[$key] = $this->assemble($first, $shifts, $buBefore, $buAfter);
    }

    private function assemble(CarbonImmutable $first, int $shifts, int $buBefore, int $buAfter): ?VacationOption
    {
        if ($shifts < 1 || $buBefore < 0 || $buAfter < 0) {
            return null;
        }

        $run = [$first];

        while (count($run) < $shifts) {
            $next = $this->nextPlanAfter($run[count($run) - 1]);

            if (! $next) {
                return null;
            }

            $run[] = $next;
        }

        $previous = $this->lastPlanBefore($first);
        $following = $this->nextPlanAfter($run[count($run) - 1]);

        if (! $previous || ! $following) {
            return null;
        }

        $dropped = [];
        $before = null;
        $after = null;

        if ($buBefore === 0) {
            // Am Tag nach einem Dienst kann der Urlaub nicht beginnen.
            if ($previous->addDay()->equalTo($first)) {
                return null;
            }

            $from = $previous->addDays(2);
            $freeFrom = $previous->addDay();
        } else {
            // Die BU-Tage decken die letzte Planschicht davor, der Urlaub schließt direkt an.
            $before = [$previous->subDays($buBefore - 1), $previous];
            $from = $previous->addDay();
            $earlier = $this->lastPlanBefore($before[0]);

            if (! $earlier) {
                return null;
            }

            $freeFrom = $earlier->addDay();
            array_push($dropped, ...$this->planDates(...$before));
        }

        $to = $following->subDay();

        if ($buAfter === 0) {
            $freeTo = $to;
        } else {
            $after = [$following, $following->addDays($buAfter - 1)];
            $later = $this->nextPlanAfter($after[1]);

            if (! $later) {
                return null;
            }

            $freeTo = $later->subDay();
            array_push($dropped, ...$this->planDates(...$after));
        }

        // BU-Tage davor und danach gibt es nur, wenn der Urlaub über einen Monatswechsel reicht.
        if ($before && $after && $from->isSameMonth($to)) {
            return null;
        }

        // Nichts vorschlagen, was sich mit schon Eingetragenem überschneidet.
        $start = $before[0] ?? $from;
        $end = $after[1] ?? $to;

        foreach ($this->absences() as $absence) {
            if ($absence->starts_on->lte($end) && $absence->ends_on->gte($start)) {
                return null;
            }

            // Je Kalendermonat nur ein BU-Block.
            if ($absence->type === 'bu') {
                foreach (array_filter([$before, $after]) as [$buFrom]) {
                    if ($absence->starts_on->isSameMonth($buFrom)) {
                        return null;
                    }
                }
            }
        }

        return new VacationOption($run, $from, $to, $before, $after, $freeFrom, $freeTo, $dropped);
    }

    private function lastPlanBefore(CarbonImmutable $date): ?CarbonImmutable
    {
        $key = '<'.$date->format('Y-m-d');

        return array_key_exists($key, $this->neighbours)
            ? $this->neighbours[$key]
            : $this->neighbours[$key] = $this->searchPlanBefore($date);
    }

    private function nextPlanAfter(CarbonImmutable $date): ?CarbonImmutable
    {
        $key = '>'.$date->format('Y-m-d');

        return array_key_exists($key, $this->neighbours)
            ? $this->neighbours[$key]
            : $this->neighbours[$key] = $this->searchPlanAfter($date);
    }

    private function searchPlanBefore(CarbonImmutable $date): ?CarbonImmutable
    {
        for ($i = 1; $i <= 62; $i++) {
            if ($this->isPlanDay($date->subDays($i))) {
                return $date->subDays($i);
            }
        }

        return null;
    }

    private function searchPlanAfter(CarbonImmutable $date): ?CarbonImmutable
    {
        for ($i = 1; $i <= 62; $i++) {
            if ($this->isPlanDay($date->addDays($i))) {
                return $date->addDays($i);
            }
        }

        return null;
    }

    private function absenceOn(CarbonImmutable $date): ?Absence
    {
        return $this->absences()->first(fn (Absence $absence) => $absence->covers($date));
    }

    /** @return Collection<int, Absence> alles außer Abgelehntem */
    private function absences(): Collection
    {
        return $this->absences ??= $this->user->absences()->counting()->orderBy('starts_on')->get();
    }
}
