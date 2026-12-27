<?php

namespace App\Timesheet;

use App\Account\YearAccount;
use App\Models\Absence;
use App\Models\FreeWish;
use App\Models\ShiftType;
use App\Models\User;
use App\Regulations\Rulebook;
use App\Schedule\Day;
use App\Schedule\Holidays;
use App\Schedule\PlannedShift;
use App\Schedule\Schedule;
use Carbon\CarbonImmutable;

/**
 * Prüft einen Zeitnachweis: Rechnet er in sich richtig, und passt er zu den
 * Diensten, Abwesenheiten und Regelwerten in der App?
 */
final class Check
{
    /** Arten, bei denen laut Nachweis Dienst war. */
    public const WORKING = ['work', 'standby', 'deployment', 'trip'];

    /** Art laut Nachweis => Art der Abwesenheit in der App. */
    public const ABSENCES = ['vacation' => 'urlaub', 'sick' => 'krank', 'bu' => 'bu'];

    /** Art laut Nachweis => Art des Freiwunschs in der App. */
    public const WISHES = ['wish1' => 'fw1', 'wish2' => 'fw2'];

    /** Abwesenheiten der App, die im Nachweis als eigene Zeile stehen müssten. */
    private const VISIBLE_ABSENCES = ['urlaub', 'krank', 'bu'];

    /** @var array<string, DayCheck> Schlüssel Y-m-d */
    public array $days = [];

    /** @var list<Finding> Ergebnisse zum Nachweis als Ganzem */
    public array $findings = [];

    private function __construct(
        public readonly Statement $statement,
        private readonly Rulebook $rules,
    ) {}

    public static function run(User $user, Statement $statement, ?Statement $previous = null): self
    {
        $check = new self($statement, Rulebook::for($user));
        $check->compareDays($user);
        $check->checkArithmetic();
        $check->checkAccounts($user, $previous);

        return $check;
    }

    /** Art des Tages laut Nachweis. */
    public static function kindOf(StatementDay $day, bool $holiday = false): string
    {
        if (self::deploymentOf($day) !== null) {
            return 'deployment';
        }

        foreach (config('workbuddy.timesheet.kinds') as $kind => $words) {

            foreach ($words as $word) {
                if (mb_stripos($day->text, $word) !== false) {
                    return $kind;
                }
            }
        }

        return $holiday ? 'holiday' : 'other';
    }

    /**
     * Ein Einsatz außerhalb des Dienstplans an diesem Tag, etwa aus der Rufbereitschaft.
     *
     * @return array{type: string, from: string, to: string}|null Schlüssel der Dienstart, erster Beginn, letztes Ende
     */
    public static function deploymentOf(StatementDay $day): ?array
    {
        foreach (config('workbuddy.timesheet.deployments') as $word => $type) {
            $details = $day->detailsNamed([$word]);

            if ($details !== []) {
                return ['type' => $type, 'from' => $details[0][1], 'to' => end($details)[2]];
            }
        }

        return null;
    }

    /** Tage mit Abweichung, ohne die vorläufigen. */
    public function deviationCount(): int
    {
        return count(array_filter($this->days, fn (DayCheck $day) => $day->status() === Finding::DEVIATION))
            + count(array_filter($this->findings, fn (Finding $finding) => $finding->isDeviation()));
    }

    public function statementMinutes(): int
    {
        return array_sum(array_map(fn (DayCheck $day) => $day->day->creditedMinutes(), $this->days));
    }

    public function appMinutes(): int
    {
        return array_sum(array_map(fn (DayCheck $day) => $day->appMinutes, $this->days));
    }

    private function compareDays(User $user): void
    {
        $statement = $this->statement;
        $first = array_key_first($statement->days);
        $last = array_key_last($statement->days);
        $from = CarbonImmutable::parse($first);
        $to = CarbonImmutable::parse($last);

        $schedule = Schedule::for($user);
        $calendar = $schedule->days($from, $to);
        $holidays = Holidays::forYear($from->year, $this->rules->state(), config('workbuddy.defaults.special_days'));

        $shiftChange = MissionTimes::shiftChange($user);
        $booked = [];

        foreach (YearAccount::for($user, $from->year, $to)->entries as $entry) {
            if ($entry->account === ShiftType::ACCOUNT_YEAR) {
                $key = $entry->date->format('Y-m-d');
                $booked[$key] = ($booked[$key] ?? 0) + $entry->minutes;
            }
        }

        $wishes = $user->freeWishes()
            ->whereDate('date', '>=', $first)
            ->whereDate('date', '<=', $last)
            ->get()
            ->keyBy(fn (FreeWish $wish) => $wish->date->format('Y-m-d'));

        foreach ($statement->days as $key => $day) {
            $app = $calendar[$key];
            $holiday = $holidays[$key] ?? null;
            $wish = $wishes->get($key);
            $kind = self::kindOf($day, $holiday !== null);

            $check = new DayCheck(
                $day->date,
                $day,
                $kind,
                $this->describe($app, $wish, $holiday?->name),
                $booked[$key] ?? 0,
                $statement->isProvisionalOn($day->date),
            );
            $this->days[$key] = $check;

            if ($this->isOpen($check)) {
                $check->add(Finding::NOTE, 'Im Nachweis noch nicht gebucht: Das Dienstende fehlt.');

                continue;
            }

            $this->compareEntries($check, $app, $wish);
            $this->checkFullShift($check);
            $this->checkDayDuty($check);

            // Kein Fehler im Nachweis, aber etwas zu tun: Mehrarbeit beantragen.
            if (! $check->provisional && ($late = MissionTimes::lateEnd($day, $shiftChange))) {
                $check->add(Finding::NOTE, MissionTimes::lateEndText($late));
            }
        }

        $this->compareAbsences($calendar);
        $this->compareCredit();
    }

    /**
     * Urlaub, Krankheit und BU-Tage: Steht dieselbe Art in der App? Tage am
     * Stück mit demselben Befund werden einmal gemeldet, am ersten Tag.
     *
     * @param  array<string, Day>  $calendar
     */
    private function compareAbsences(array $calendar): void
    {
        $runs = [];

        foreach ($this->days as $key => $check) {
            $type = self::ABSENCES[$check->kind] ?? null;
            $found = $calendar[$key]->absence;

            if ($type === null || $found?->type === $type) {
                continue;
            }

            $state = $type.'|'.($found?->label() ?? '');
            $last = array_key_last($runs);

            if ($last !== null && $runs[$last]['state'] === $state && end($runs[$last]['checks'])->date->addDay()->equalTo($check->date)) {
                $runs[$last]['checks'][] = $check;
            } else {
                $runs[] = ['state' => $state, 'type' => $type, 'found' => $found?->label(), 'checks' => [$check]];
            }
        }

        foreach ($runs as $run) {
            $first = $run['checks'][0];
            $last = end($run['checks']);
            $wanted = Absence::TYPES[$run['type']];
            $span = count($run['checks']) > 1 ? " bis {$last->date->isoFormat('D.M.')}" : '';

            $first->add(Finding::DEVIATION, $run['found']
                ? "Im Nachweis steht {$wanted}{$span}, in der App {$run['found']}."
                : "Im Nachweis steht {$wanted}{$span}, in der App nicht.");
        }
    }

    /** Ein Dienst, der im Nachweis begonnen, aber noch nicht bewertet ist. */
    private function isOpen(DayCheck $check): bool
    {
        return $check->kind === 'work' && $check->day->value('credit') === null && $check->day->value('actual') === null;
    }

    private function compareEntries(DayCheck $check, Day $app, ?FreeWish $wish): void
    {
        $shifts = $app->activeShifts();
        $names = implode(', ', array_map(fn (PlannedShift $shift) => $shift->type->name, $shifts));
        $absence = $app->absence;

        if (in_array($check->kind, self::WORKING, true)) {
            if ($shifts === []) {
                $check->add(Finding::DEVIATION, $app->isPossible()
                    ? 'Laut Nachweis war Dienst. In der App ist der Tag noch nicht als Dienst bestätigt.'
                    : 'Laut Nachweis war Dienst. In der App ist keiner eingetragen.');
            }

            return;
        }

        // Rufbereitschaft steht in der App höchstens als Nebendienst; der ist kein Widerspruch zum Nachweis.
        if ($check->kind === 'oncall') {
            $shifts = $app->dutyShifts();
            $names = implode(', ', array_map(fn (PlannedShift $shift) => $shift->type->name, $shifts));
        }

        // Eine Bezeichnung, die die App nicht kennt, aber mit Stunden: Ein Dienst in der App ist dann plausibel.
        if ($check->kind === 'other' && $check->day->creditedMinutes() > 0) {
            $shifts = [];
        }

        if ($shifts !== []) {
            $check->add(Finding::DEVIATION, "In der App steht ein Dienst ({$names}), im Nachweis steht „{$check->day->text}“.");
        }

        if (isset(self::ABSENCES[$check->kind])) {
            // Urlaub, Krankheit und BU-Tage werden je Zeitraum verglichen, siehe compareAbsences().
            return;
        }

        if ($absence && in_array($absence->type, self::VISIBLE_ABSENCES, true) && ! in_array($check->kind, ['other', 'oncall'], true)) {
            $check->add(Finding::DEVIATION, "In der App steht {$absence->label()}, im Nachweis „{$check->day->text}“.");
        }

        if ($kind = self::WISHES[$check->kind] ?? null) {
            $label = FreeWish::KINDS[$kind];

            if (! $wish) {
                $check->add(Finding::NOTE, "Im Nachweis steht ein genehmigter {$label}, in der App ist keiner eingetragen.");
            } elseif ($wish->kind !== $kind) {
                $check->add(Finding::NOTE, "Im Nachweis steht {$label}, in der App {$wish->label()}.");
            } elseif ($wish->status !== Absence::STATUS_APPROVED) {
                $check->add(Finding::NOTE, "Der {$label} ist laut Nachweis genehmigt, in der App steht er als „{$wish->statusLabel()}“.");
            }
        }
    }

    /**
     * Rechnet der Nachweis einen ganzen 24-Stunden-Dienst so, wie die Regeln es
     * vorsehen: Schichtwert aufs Jahreskonto, Mehr-Anwesenheit als Gleitzeit bis zur Grenze.
     */
    private function checkFullShift(DayCheck $check): void
    {
        $day = $check->day;

        if ($check->kind !== 'work' || ! in_array($day->plan, config('workbuddy.timesheet.full_shift_plans'), true) || ! $day->from || ! $day->to) {
            return;
        }

        $credit = $this->rules->number('shift_credit_hours');

        if ($day->value('credit') !== null && abs($day->value('credit') - $credit) > 0.011) {
            $check->add(Finding::DEVIATION, "Der Nachweis rechnet für den 24-Stunden-Dienst {$this->hours($day->value('credit'))} an, nach den Regelwerten sind es {$this->hours($credit)}.");
        }

        // Anwesenheit über 24 Stunden hinaus; vor Beginn des Gleitzeitfensters zählt sie nicht.
        $start = max($this->clock($day->from), $this->clock(config('workbuddy.timesheet.flex_window_start')));
        $extra = ($this->clock($day->to) - $start) / 60;
        $actual = $credit + $extra;
        $flex = min($extra, $this->rules->number('flex_minutes') / 60);

        if ($day->value('actual') !== null && abs($day->value('actual') - $actual) > 0.011) {
            $check->add(Finding::DEVIATION, "Ist-Stunden im Nachweis {$this->hours($day->value('actual'))}, aus den Stempelzeiten ergeben sich {$this->hours($actual)}.");
        }

        if (abs(($day->value('flex') ?? 0.0) - $flex) > 0.011) {
            $check->add(Finding::DEVIATION, "Gleitzeit im Nachweis {$this->hours($day->value('flex') ?? 0.0)}, aus den Stempelzeiten ergeben sich {$this->hours($flex)}.");
        }
    }

    /** Tagesdienst: Anwesenheit minus Pause sind die Ist-Stunden, der Unterschied zum Tageswert ist Gleitzeit. */
    private function checkDayDuty(DayCheck $check): void
    {
        $day = $check->day;

        if ($check->kind !== 'work' || ! in_array($day->plan, config('workbuddy.timesheet.day_duty_plans'), true) || ! $day->from || ! $day->to || $day->value('actual') === null) {
            return;
        }

        $actual = ($this->clock($day->to) - $this->clock($day->from) - config('workbuddy.timesheet.day_duty_break_minutes')) / 60;
        $flex = $actual - $this->rules->number('day_duty_hours');

        if (abs($day->value('actual') - $actual) > 0.011) {
            $check->add(Finding::DEVIATION, "Ist-Stunden im Nachweis {$this->hours($day->value('actual'))}, aus den Stempelzeiten ergeben sich {$this->hours($actual)}.");
        }

        if (abs(($day->value('flex') ?? 0.0) - $flex) > 0.011) {
            $check->add(Finding::DEVIATION, "Gleitzeit im Nachweis {$this->hours($day->value('flex') ?? 0.0)}, aus den Stempelzeiten ergeben sich {$this->hours($flex)}.");
        }
    }

    /**
     * Vergleicht die angerechneten Stunden. Urlaub und Krankheit am Stück werden
     * zusammen verglichen, weil die App die Schichten anders auf die Tage verteilen kann.
     */
    private function compareCredit(): void
    {
        $groups = [];
        $previous = null;

        foreach ($this->days as $key => $check) {
            $block = in_array($check->kind, ['vacation', 'sick'], true) ? $check->kind : null;

            if ($block !== null && $block === $previous) {
                $groups[array_key_last($groups)][] = $key;
            } else {
                $groups[] = [$key];
            }

            $previous = $block;
        }

        foreach ($groups as $keys) {
            $checks = array_map(fn (string $key) => $this->days[$key], $keys);
            $open = array_filter($checks, fn (DayCheck $check) => $this->isOpen($check));

            if ($open !== []) {
                continue;
            }

            $stated = array_sum(array_map(fn (DayCheck $check) => $check->day->creditedMinutes(), $checks));
            $booked = array_sum(array_map(fn (DayCheck $check) => $check->appMinutes, $checks));

            if ($stated === $booked) {
                continue;
            }

            $first = $checks[0];
            $text = "Angerechnet laut Nachweis {$this->hours($stated / 60)}, in der App {$this->hours($booked / 60)}.";

            if (count($checks) > 1) {
                $last = end($checks);
                $label = $first->kind === 'vacation' ? 'Urlaub' : 'Krankheit';
                $text = "{$label} bis {$last->date->isoFormat('D.M.')}: ".$text;
            }

            $first->add(Finding::DEVIATION, $text);
        }
    }

    /** Stimmen die Summenzeile und die Zählung der Urlaubsschichten? */
    private function checkArithmetic(): void
    {
        $statement = $this->statement;
        $missing = $statement->missingDays();

        if ($missing !== []) {
            $first = $missing[0]->isoFormat('D.M.');
            $last = end($missing)->isoFormat('D.M.');
            $days = count($missing) === 1 ? "Der {$first} fehlt" : count($missing)." Tage fehlen, vom {$first} bis {$last}";
            $this->findings[] = new Finding(Finding::DEVIATION, "Der Nachweis wurde nicht vollständig gelesen: {$days}. Solange das so ist, wird nichts daraus übernommen.", 'Unvollständig gelesen');
        }

        if ($statement->sums === []) {
            $this->findings[] = new Finding(Finding::DEVIATION, 'Die Summenzeile des Nachweises wurde nicht gefunden, die Tageswerte lassen sich nicht gegenrechnen.', 'Summen');

            return;
        }

        $wrong = [];

        foreach ($statement->sums as $key => $sum) {
            $total = $statement->total($key);

            if (abs($total - $sum) > 0.011) {
                $label = Reader::LABELS[$key] ?? $key;
                $wrong[] = "{$label}: Summe im Nachweis {$this->number($sum)}, die Tage ergeben {$this->number($total)}";
            }
        }

        $this->findings[] = $wrong === []
            ? new Finding(Finding::OK, 'Die Summenzeile passt zu den Tageswerten.', 'Summen')
            : new Finding(Finding::DEVIATION, implode('. ', $wrong).'.', 'Summen');

        // Urlaubsschichten: Tage mit Urlaub, an denen eine Schicht angerechnet wurde.
        $taken = count(array_filter(
            $this->days,
            fn (DayCheck $check) => $check->kind === 'vacation' && $check->day->creditedMinutes() > 0,
        ));
        $column = $statement->total('vacation');
        $label = config('workbuddy.timesheet.accounts.vacation');
        $before = $statement->previousBalance($label);
        $after = $statement->balance($label);

        if ($taken > 0 || $column > 0) {
            $parts = [];

            if (abs($column - $taken) > 0.011) {
                $parts[] = "An {$taken} Urlaubstagen wurde eine Schicht angerechnet, in der Spalte Urlaubsschichten stehen {$this->number($column)}";
            }

            if ($before !== null && $after !== null && abs(($before - $after) - $taken) > 0.011) {
                $parts[] = "Der Resturlaub fällt von {$this->number($before)} auf {$this->number($after)}, angerechnet wurden {$taken} Schichten";
            } elseif ($parts !== [] && $before !== null && $after !== null) {
                $parts[] = "Der Resturlaub fällt von {$this->number($before)} auf {$this->number($after)}, das passt zu {$taken} Schichten";
            }

            $this->findings[] = $parts === []
                ? new Finding(Finding::OK, $taken === 1 ? 'Eine Urlaubsschicht, Spalte und Resturlaub passen dazu.' : "{$taken} Urlaubsschichten, Spalte und Resturlaub passen dazu.", 'Urlaub')
                : new Finding(Finding::DEVIATION, implode('. ', $parts).'.', 'Urlaub');
        }
    }

    /** Passen die Kontostände zum Vormonat und zur App? */
    private function checkAccounts(User $user, ?Statement $previous): void
    {
        $statement = $this->statement;
        $labels = config('workbuddy.timesheet.accounts');

        $flexBefore = $statement->previousBalance($labels['flex']);
        $flexAfter = $statement->balance($labels['flex']);

        if ($flexBefore !== null && $flexAfter !== null) {
            $expected = round($flexBefore + $statement->total('flex'), 2);
            $this->findings[] = abs($expected - $flexAfter) <= 0.011
                ? new Finding(Finding::OK, "{$this->number($flexBefore)} aus dem Vormonat plus {$this->number($statement->total('flex'))} ergibt {$this->number($flexAfter)}.", 'Gleitzeitkonto')
                : new Finding(Finding::DEVIATION, "{$this->number($flexBefore)} aus dem Vormonat plus {$this->number($statement->total('flex'))} wären {$this->number($expected)}, im Nachweis steht {$this->number($flexAfter)}.", 'Gleitzeitkonto');
        }

        $open = $statement->balance($labels['year']);

        if ($open === null) {
            return;
        }

        $credited = $statement->total('credit');
        $before = $previous?->balance($labels['year']);

        if ($before === null) {
            $this->findings[] = new Finding(Finding::NOTE, "Im Nachweis stehen {$this->balance($open)}. Lade auch den Nachweis des Vormonats hoch, dann prüfe ich, ob der Stand dazu passt.", 'Jahresarbeitszeitkonto');
        } else {
            $expected = round($before - $credited, 2);
            $this->findings[] = abs($expected - $open) <= 0.011
                ? new Finding(Finding::OK, "Vormonat {$this->balance($before)}, in diesem Monat {$this->hours($credited)} angerechnet, ergibt {$this->balance($open)}.", 'Jahresarbeitszeitkonto')
                : new Finding(Finding::DEVIATION, "Vormonat {$this->balance($before)}, in diesem Monat {$this->hours($credited)} angerechnet: Das wären {$this->balance($expected)}, im Nachweis stehen {$this->balance($open)}.", 'Jahresarbeitszeitkonto');
        }

        $shiftHours = $this->rules->number('shift_credit_hours');
        $inShifts = $statement->balance($labels['shifts']);

        if ($inShifts !== null && $shiftHours > 0 && abs($open / $shiftHours - $inShifts) > 0.011) {
            $this->findings[] = new Finding(Finding::DEVIATION, "{$this->number($open)} Stunden sind {$this->number(round($open / $shiftHours, 2))} Schichten, im Nachweis stehen {$this->number($inShifts)}.", 'Schichten Über-/Unterdeckung');
        }

        // Der Stand der App zum selben Tag: Soll minus alles, was bis dahin gebucht ist.
        $account = YearAccount::for($user, $statement->to->year, $statement->to);
        $appOpen = round(($account->target() - $account->done()) / 60, 2);

        $this->findings[] = abs($appOpen - $open) <= 0.011
            ? new Finding(Finding::OK, "Nachweis und App kommen zum {$statement->to->isoFormat('D.M.')} auf denselben Stand: {$this->balance($open)}.", 'Stand in der App')
            : new Finding(Finding::NOTE, "Zum {$statement->to->isoFormat('D.M.')} stehen im Nachweis {$this->balance($open)}, in der App {$this->balance($appOpen)}. Der Unterschied kann auch aus Monaten kommen, für die noch kein Nachweis übernommen ist.", 'Stand in der App');
    }

    private function describe(Day $app, ?FreeWish $wish, ?string $holiday): string
    {
        $parts = array_map(fn (PlannedShift $shift) => $shift->type->name, $app->activeShifts());

        if ($app->absence) {
            $parts[] = $app->absence->label();
        }

        if ($wish) {
            $parts[] = $wish->label();
        }

        if ($holiday) {
            $parts[] = $holiday;
        }

        if ($parts === [] && $app->isPossible()) {
            $parts[] = 'möglicher Dienst, nicht bestätigt';
        }

        return $parts === [] ? 'frei' : implode(', ', $parts);
    }

    /** Minuten seit Mitternacht des Tages, an dem der Dienst begann; das Ende liegt am Folgetag. */
    private function clock(string $time): int
    {
        return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
    }

    private function number(float $value): string
    {
        return number_format($value, 2, ',', '.');
    }

    private function hours(float $value): string
    {
        return $this->number($value)."\u{a0}h";
    }

    /** Stand des Jahresarbeitszeitkontos in Worten: Der Nachweis führt offene Stunden, negativ heißt Plus. */
    private function balance(float $open): string
    {
        return $open >= 0
            ? "noch {$this->hours($open)} offen"
            : "{$this->hours(-$open)} über dem Soll";
    }
}
