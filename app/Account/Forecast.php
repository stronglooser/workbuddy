<?php

namespace App\Account;

use App\Models\ShiftType;
use App\Models\User;
use App\Schedule\Schedule;
use Carbon\CarbonImmutable;

/**
 * Hochrechnung des Jahreskontos zum Jahresende: Was feststeht (gebucht), was
 * eingetragen ist (geplant) und was für die Monate ohne Dienstplan geschätzt
 * wird. Geschätzt wird mit dem eigenen Schnitt der letzten Monate, solange
 * dafür genug Monate vorliegen, sonst mit dem Wert, der sich aus den Regeln
 * ergibt. Die Regeln begrenzen jede Schätzung auf die Schichten, die in
 * einem Monat möglich sind.
 */
final class Forecast
{
    public const STATUS_PROVEN = 'belegt';

    public const STATUS_BOOKED = 'gebucht';

    public const STATUS_RUNNING = 'laufend';

    public const STATUS_PLANNED = 'geplant';

    public const STATUS_OPEN = 'offen';

    public const STATUS_LABELS = [
        self::STATUS_PROVEN => 'Nachweis',
        self::STATUS_BOOKED => 'gebucht',
        self::STATUS_RUNNING => 'läuft',
        self::STATUS_PLANNED => 'geplant',
        self::STATUS_OPEN => 'geschätzt',
    ];

    public const BASIS_DATA = 'schnitt';

    public const BASIS_RULE = 'regel';

    /** @var array<int, array{status: string, estimate: int, low: int, high: int}> je Monat */
    public readonly array $months;

    /** Monate, aus denen der eigene Schnitt gebildet wurde. */
    public readonly int $dataMonths;

    /** Eigener Schnitt an Dienststunden je Monat, in Minuten; null: keine Daten. */
    public readonly ?int $dataAverage;

    /** Dienststunden je Monat, die sich aus den Regeln ergeben, in Minuten. */
    public readonly int $ruleAverage;

    /** Grundlage der Schätzung: eigener Schnitt oder Regel. */
    public readonly string $basis;

    /** Urlaub, der noch nicht eingetragen ist und in die Schätzung eingeht, in Schichten. */
    public readonly int $openVacation;

    public function __construct(private readonly YearAccount $account, Schedule $schedule, User $user)
    {
        $rules = $account->rules;
        $today = $account->today;
        $year = $account->year;
        $shift = $rules->minutes('shift_credit_hours');

        [$this->dataMonths, $this->dataAverage] = $this->experience($schedule);

        $holidays = 0;

        foreach ($account->entries as $entry) {
            $holidays += $entry->kind === 'holiday' ? $entry->minutes : 0;
        }

        // Nach Regel: Jahressoll ohne Urlaub und Feiertage, gleichmäßig auf zwölf Monate.
        $this->ruleAverage = max(0, (int) round(($account->target() - $holidays - $rules->int('vacation_shifts') * $shift) / 12));
        $this->basis = $this->dataAverage !== null && $this->dataMonths >= (int) config('workbuddy.forecast.min_months')
            ? self::BASIS_DATA
            : self::BASIS_RULE;

        $proven = $user->timesheets()
            ->whereDate('month', '>=', sprintf('%d-01-01', $year))
            ->whereDate('month', '<=', sprintf('%d-12-31', $year))
            ->get()
            ->mapWithKeys(fn ($timesheet) => [$timesheet->month->month => true]);

        $withShifts = [];

        foreach ($account->entries as $entry) {
            if ($entry->kind === 'shift' && $entry->account === ShiftType::ACCOUNT_YEAR) {
                $withShifts[$entry->date->month] = true;
            }
        }

        $known = $account->months();
        $perMonth = $this->perMonth();
        $months = [];

        for ($month = 1; $month <= 12; $month++) {
            $first = CarbonImmutable::create($year, $month, 1);

            $status = match (true) {
                $first->endOfMonth()->lt($today) => isset($proven[$month]) ? self::STATUS_PROVEN : self::STATUS_BOOKED,
                $first->lte($today) => self::STATUS_RUNNING,
                isset($withShifts[$month]) => self::STATUS_PLANNED,
                default => self::STATUS_OPEN,
            };

            $open = $status === self::STATUS_OPEN;
            // Urlaubs-, Krankheits- und Lehrgangstage zählen schon als Schichten des Monats.
            $room = fn (string $key) => max(0, $rules->int($key) - $known[$month]['shifts']) * $shift;

            $months[$month] = [
                'status' => $status,
                'estimate' => $open ? min($perMonth, $room('month_max_shifts')) : 0,
                'low' => $open ? $room('month_min_shifts') : 0,
                'high' => $open ? $room('month_max_shifts') : 0,
            ];
        }

        $this->months = $months;
        $this->openVacation = $this->openMonths() > 0
            ? max(0, $rules->int('vacation_shifts') - $account->vacationUsed())
            : 0;
    }

    /** Geschätzte Dienststunden je offenem Monat, in Minuten, vor der Begrenzung durch die Regeln. */
    public function perMonth(): int
    {
        return $this->basis === self::BASIS_DATA ? (int) $this->dataAverage : $this->ruleAverage;
    }

    public function openMonths(): int
    {
        return count($this->openMonthNumbers());
    }

    /** @return list<int> */
    public function openMonthNumbers(): array
    {
        return array_keys(array_filter($this->months, fn (array $month) => $month['status'] === self::STATUS_OPEN));
    }

    /** Gibt es überhaupt etwas zu schätzen? */
    public function hasEstimate(): bool
    {
        return $this->openMonths() > 0;
    }

    public function vacationMinutes(): int
    {
        return $this->openVacation * $this->account->rules->minutes('shift_credit_hours');
    }

    /** Geschätzter Teil: Dienste der offenen Monate und Urlaub, der noch nicht eingetragen ist. */
    public function estimated(): int
    {
        return array_sum(array_column($this->months, 'estimate')) + $this->vacationMinutes();
    }

    /** Stand des Jahreskontos zum Jahresende: gebucht, geplant und geschätzt. */
    public function total(): int
    {
        return $this->account->done() + $this->account->planned() + $this->estimated();
    }

    /** Hochgerechneter Stand gegen das Jahressoll; negativ: unter dem Soll. */
    public function balance(): int
    {
        return $this->total() - $this->account->target();
    }

    /** Spanne nach den Regeln: jeder offene Monat mit den wenigsten Schichten. */
    public function lowBalance(): int
    {
        return $this->account->done() + $this->account->planned() + array_sum(array_column($this->months, 'low')) - $this->account->target();
    }

    /** Spanne nach den Regeln: jeder offene Monat mit den meisten Schichten. */
    public function highBalance(): int
    {
        return $this->account->done() + $this->account->planned() + array_sum(array_column($this->months, 'high')) - $this->account->target();
    }

    /**
     * Dienststunden, die jeder offene Monat im Schnitt braucht, damit das
     * Jahressoll genau erreicht wird. null: kein Monat offen.
     */
    public function neededPerMonth(): ?int
    {
        if (! $this->hasEstimate()) {
            return null;
        }

        return (int) ceil(max(0, $this->account->remaining() - $this->vacationMinutes()) / $this->openMonths());
    }

    /** Hochgerechneter Saldo zum Jahresende, Freiwilligendienst-Konto eingerechnet. */
    public function yearEndBalance(): int
    {
        return $this->account->yearEndBalance() + $this->estimated();
    }

    public function overtimeTransfer(): int
    {
        return (int) floor(max(0, $this->yearEndBalance()) * $this->account->rules->number('overtime_transfer_percent') / 100);
    }

    /**
     * Der eigene Schnitt: Dienststunden auf dem Jahreskonto je abgeschlossenem
     * Monat vor heute. Es zählen die Monate ab dem ersten mit Diensten, damit
     * die Zeit vor Beginn der Aufzeichnung den Schnitt nicht drückt.
     *
     * @return array{int, ?int} Zahl der Monate, Minuten je Monat
     */
    private function experience(Schedule $schedule): array
    {
        $today = $this->account->today;
        $end = $today->startOfMonth()->subDay();
        $start = $today->startOfMonth()->subMonths((int) config('workbuddy.forecast.window_months'));
        $sums = [];

        // Was ins Jahr des Kontos fällt, ist dort schon gerechnet.
        foreach ($this->account->entries as $entry) {
            if ($entry->kind === 'shift' && $entry->account === ShiftType::ACCOUNT_YEAR && $entry->date->gte($start) && $entry->date->lte($end)) {
                $key = $entry->date->format('Y-m');
                $sums[$key] = ($sums[$key] ?? 0) + $entry->minutes;
            }
        }

        $yearStart = CarbonImmutable::create($this->account->year, 1, 1);
        $yearEnd = CarbonImmutable::create($this->account->year, 12, 31);

        foreach ([[$start, $end->min($yearStart->subDay())], [$start->max($yearEnd->addDay()), $end]] as [$from, $to]) {
            if ($from->gt($to)) {
                continue;
            }

            foreach ($schedule->activeShifts($from, $to) as $shift) {
                if ($shift->type->account === ShiftType::ACCOUNT_YEAR) {
                    $key = $shift->date->format('Y-m');
                    $sums[$key] = ($sums[$key] ?? 0) + $shift->credited();
                }
            }
        }

        $sums = array_filter($sums);

        if ($sums === []) {
            return [0, null];
        }

        $first = CarbonImmutable::parse(min(array_keys($sums)).'-01');
        $count = (int) round($first->diffInMonths($end->startOfMonth())) + 1;

        return [$count, (int) round(array_sum($sums) / $count)];
    }
}
