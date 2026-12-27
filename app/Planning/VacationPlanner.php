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

    /*
     * Gerechnet wird mit Tagesnummern (Tage seit 1.1.1970) statt mit Datumsobjekten.
     * Der Planer prüft für ein Jahr tausende Varianten; mit Datumsobjekten brauchte
     * die Seite bei vielen Einträgen mehrere Sekunden und hielt den Server auf.
     * Datumsobjekte entstehen erst für die Vorschläge, die angezeigt werden.
     */

    /** @var array<int, bool> Tagesnummer => Planschicht an diesem Tag */
    private array $plan = [];

    /** @var array<int, ?int> nächste Planschicht nach dieser Tagesnummer */
    private array $next = [];

    /** @var array<int, ?int> letzte Planschicht vor dieser Tagesnummer */
    private array $previous = [];

    /** @var array<int, CarbonImmutable> */
    private array $dates = [];

    /** @var array<int, string> Tagesnummer => Y-m */
    private array $months = [];

    /** @var Collection<int, Absence>|null */
    private ?Collection $absences = null;

    /** @var list<array{int, int, string}>|null Abwesenheiten als erster Tag, letzter Tag, Art */
    private ?array $spans = null;

    /** @var array<int, Absence>|null Tagesnummer => erste Abwesenheit an diesem Tag */
    private ?array $absenceByDay = null;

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
        return $this->isPlan(self::number($date));
    }

    /** Ist der Jahresplan für diesen Tag nur aus dem Muster gerechnet und noch nicht abgeglichen? */
    public function provisionalOn(CarbonImmutable $date): bool
    {
        return (bool) $this->schedule->planRuleOn($date)?->isProvisionalOn($date);
    }

    /** @return list<CarbonImmutable> Schichten des Jahresplans im Zeitraum */
    public function planDates(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_map($this->date(...), $this->planNumbers(self::number($from), self::number($to)));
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
        return array_map($this->toOption(...), $this->candidates(self::number($from), self::number($to), $shifts, $withBu));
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
        $wantFrom = self::number($from);
        $wantTo = self::number($to);
        $found = [];

        foreach ($this->planNumbers($wantFrom - 45, $wantTo) as $first) {
            for ($shifts = $min; $shifts <= $max; $shifts++) {
                foreach ($this->variants($first, $shifts, $withBu) as $option) {
                    if ($option['freeFrom'] > $wantFrom || $option['freeTo'] < $wantTo) {
                        continue;
                    }

                    $key = $shifts.'-'.$option['bu'];

                    if (! isset($found[$key]) || $option['free'] > $found[$key]['free']) {
                        $found[$key] = $option;
                    }
                }
            }
        }

        $best = array_filter($found, function (array $option) use ($found) {
            foreach ($found as $other) {
                if (count($other['run']) <= count($option['run']) && $other['bu'] <= $option['bu']
                    && (count($other['run']) < count($option['run']) || $other['bu'] < $option['bu'])) {
                    return false;
                }
            }

            return true;
        });

        usort($best, fn (array $a, array $b) => [count($a['run']), $a['bu']] <=> [count($b['run']), $b['bu']]);

        return array_map($this->toOption(...), $best);
    }

    /**
     * Was bringt ein Block je Größe im besten Fall: freie Tage am Stück ohne
     * und mit BU-Tagen.
     *
     * @return array<int, array{plain: ?VacationOption, bu: ?VacationOption}> je Zahl der Urlaubsschichten
     */
    public function bestBySize(int $year, int $upTo = 6): array
    {
        $from = self::number(CarbonImmutable::create($year, 1, 1));
        $to = self::number(CarbonImmutable::create($year, 12, 31));
        $min = max(1, $this->rules->int('vacation_block_min_shifts'));
        $table = [];

        for ($shifts = $min; $shifts <= max($min, $upTo); $shifts++) {
            $plain = $this->candidates($from, $to, $shifts, false)[0] ?? null;
            $bu = $this->candidates($from, $to, $shifts, true)[0] ?? null;

            $table[$shifts] = [
                'plain' => $plain ? $this->toOption($plain) : null,
                'bu' => $bu && $bu['bu'] > 0 ? $this->toOption($bu) : null,
            ];
        }

        return $table;
    }

    /**
     * Baut den Vorschlag neu aus seinen Eckdaten, etwa beim Übernehmen.
     */
    public function option(CarbonImmutable $first, int $shifts, int $buBefore, int $buAfter): ?VacationOption
    {
        $number = self::number($first);
        $candidate = $this->isPlan($number) ? $this->build($number, $shifts, $buBefore, $buAfter) : null;

        return $candidate ? $this->toOption($candidate) : null;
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
        $this->spans = null;
        $this->absenceByDay = null;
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
     * Vorschläge als Zahlen, beste zuerst: längste freie Zeit, wenigste BU-Tage,
     * meiste Wochenendtage, frühester Beginn.
     *
     * @return list<array<string, mixed>>
     */
    private function candidates(int $from, int $to, int $shifts, bool $withBu): array
    {
        $candidates = [];

        foreach ($this->planNumbers($from, $to) as $first) {
            array_push($candidates, ...$this->variants($first, $shifts, $withBu));
        }

        foreach ($candidates as &$candidate) {
            $candidate['weekend'] = self::weekendDays($candidate['freeFrom'], $candidate['freeTo']);
        }

        unset($candidate);

        usort($candidates, fn (array $a, array $b) => [$b['free'], $a['bu'], $b['weekend'], $a['from']]
            <=> [$a['free'], $b['bu'], $a['weekend'], $b['from']]);

        return $candidates;
    }

    /**
     * Alle sinnvollen Varianten für einen Block, der mit dieser Planschicht beginnt.
     *
     * @return list<array<string, mixed>>
     */
    private function variants(int $first, int $shifts, bool $withBu): array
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

        // Weg mit allem, was bei gleichem Einsatz von einer anderen Variante übertroffen wird.
        return array_values(array_filter($variants, function (array $option) use ($variants) {
            foreach ($variants as $other) {
                if ($other['bu'] <= $option['bu'] && $other['free'] >= $option['free']
                    && ($other['bu'] < $option['bu'] || $other['free'] > $option['free'])) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * Ein Block aus so vielen Planschichten ab $first mit BU-Tagen davor und danach, als Tagesnummern.
     *
     * @return array<string, mixed>|null
     */
    private function build(int $first, int $shifts, int $buBefore, int $buAfter): ?array
    {
        if ($shifts < 1 || $buBefore < 0 || $buAfter < 0) {
            return null;
        }

        $run = [$first];

        while (count($run) < $shifts) {
            $next = $this->nextPlan($run[count($run) - 1]);

            if ($next === null) {
                return null;
            }

            $run[] = $next;
        }

        $previous = $this->previousPlan($first);
        $following = $this->nextPlan($run[count($run) - 1]);

        if ($previous === null || $following === null) {
            return null;
        }

        $dropped = [];
        $before = null;
        $after = null;

        if ($buBefore === 0) {
            // Am Tag nach einem Dienst kann der Urlaub nicht beginnen.
            if ($previous + 1 === $first) {
                return null;
            }

            $from = $previous + 2;
            $freeFrom = $previous + 1;
        } else {
            // Die BU-Tage decken die letzte Planschicht davor, der Urlaub schließt direkt an.
            $before = [$previous - ($buBefore - 1), $previous];
            $from = $previous + 1;
            $earlier = $this->previousPlan($before[0]);

            if ($earlier === null) {
                return null;
            }

            $freeFrom = $earlier + 1;
            array_push($dropped, ...$this->planNumbers(...$before));
        }

        $to = $following - 1;

        if ($buAfter === 0) {
            $freeTo = $to;
        } else {
            $after = [$following, $following + $buAfter - 1];
            $later = $this->nextPlan($after[1]);

            if ($later === null) {
                return null;
            }

            $freeTo = $later - 1;
            array_push($dropped, ...$this->planNumbers(...$after));
        }

        // BU-Tage davor und danach gibt es nur, wenn der Urlaub über einen Monatswechsel reicht.
        if ($before && $after && $this->month($from) === $this->month($to)) {
            return null;
        }

        // Nichts vorschlagen, was sich mit schon Eingetragenem überschneidet.
        $start = $before[0] ?? $from;
        $end = $after[1] ?? $to;

        foreach ($this->spans() as [$absenceFrom, $absenceTo, $type]) {
            if ($absenceFrom <= $end && $absenceTo >= $start) {
                return null;
            }

            // Je Kalendermonat nur ein BU-Block.
            if ($type === 'bu') {
                foreach (array_filter([$before, $after]) as [$buFrom]) {
                    if ($this->month($absenceFrom) === $this->month($buFrom)) {
                        return null;
                    }
                }
            }
        }

        return [
            'run' => $run,
            'from' => $from,
            'to' => $to,
            'before' => $before,
            'after' => $after,
            'freeFrom' => $freeFrom,
            'freeTo' => $freeTo,
            'dropped' => $dropped,
            'free' => $freeTo - $freeFrom + 1,
            'bu' => $buBefore + $buAfter,
        ];
    }

    /** @param  array<string, mixed>  $candidate */
    private function toOption(array $candidate): VacationOption
    {
        $pair = fn (?array $days) => $days ? [$this->date($days[0]), $this->date($days[1])] : null;

        return new VacationOption(
            array_map($this->date(...), $candidate['run']),
            $this->date($candidate['from']),
            $this->date($candidate['to']),
            $pair($candidate['before']),
            $pair($candidate['after']),
            $this->date($candidate['freeFrom']),
            $this->date($candidate['freeTo']),
            array_map($this->date(...), $candidate['dropped']),
        );
    }

    private function lastPlanBefore(CarbonImmutable $date): ?CarbonImmutable
    {
        $number = $this->previousPlan(self::number($date));

        return $number === null ? null : $this->date($number);
    }

    private function nextPlanAfter(CarbonImmutable $date): ?CarbonImmutable
    {
        $number = $this->nextPlan(self::number($date));

        return $number === null ? null : $this->date($number);
    }

    private function previousPlan(int $day): ?int
    {
        if (! array_key_exists($day, $this->previous)) {
            $this->previous[$day] = null;

            for ($i = 1; $i <= 62; $i++) {
                if ($this->isPlan($day - $i)) {
                    $this->previous[$day] = $day - $i;
                    break;
                }
            }
        }

        return $this->previous[$day];
    }

    private function nextPlan(int $day): ?int
    {
        if (! array_key_exists($day, $this->next)) {
            $this->next[$day] = null;

            for ($i = 1; $i <= 62; $i++) {
                if ($this->isPlan($day + $i)) {
                    $this->next[$day] = $day + $i;
                    break;
                }
            }
        }

        return $this->next[$day];
    }

    private function isPlan(int $day): bool
    {
        return $this->plan[$day] ??= $this->schedule->planShiftOn($this->date($day)) !== null;
    }

    /** @return list<int> Planschichten von $from bis $to */
    private function planNumbers(int $from, int $to): array
    {
        $days = [];

        for ($day = $from; $day <= $to; $day++) {
            if ($this->isPlan($day)) {
                $days[] = $day;
            }
        }

        return $days;
    }

    private function absenceOn(CarbonImmutable $date): ?Absence
    {
        if ($this->absenceByDay === null) {
            $this->absenceByDay = [];

            foreach ($this->absences() as $absence) {
                $to = self::number($absence->ends_on);

                for ($day = self::number($absence->starts_on); $day <= $to; $day++) {
                    $this->absenceByDay[$day] ??= $absence;
                }
            }
        }

        return $this->absenceByDay[self::number($date)] ?? null;
    }

    /** @return list<array{int, int, string}> */
    private function spans(): array
    {
        return $this->spans ??= $this->absences()
            ->map(fn (Absence $absence) => [self::number($absence->starts_on), self::number($absence->ends_on), $absence->type])
            ->values()
            ->all();
    }

    /** @return Collection<int, Absence> alles außer Abgelehntem */
    private function absences(): Collection
    {
        return $this->absences ??= $this->user->absences()->counting()->orderBy('starts_on')->get();
    }

    /** Tagesnummer eines Kalendertags, unabhängig von Uhrzeit und Zeitzone. */
    private static function number(CarbonImmutable $date): int
    {
        return intdiv(gmmktime(0, 0, 0, $date->month, $date->day, $date->year), 86400);
    }

    private function date(int $day): CarbonImmutable
    {
        return $this->dates[$day] ??= CarbonImmutable::parse(gmdate('Y-m-d', $day * 86400));
    }

    private function month(int $day): string
    {
        return $this->months[$day] ??= gmdate('Y-m', $day * 86400);
    }

    /** Samstage und Sonntage von $from bis $to. Der 1.1.1970 war ein Donnerstag. */
    private static function weekendDays(int $from, int $to): int
    {
        $count = 0;

        for ($day = $from; $day <= $to; $day++) {
            $count += ($day + 3) % 7 >= 5 ? 1 : 0;
        }

        return $count;
    }
}
