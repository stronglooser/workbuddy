<?php

namespace App\Planning;

use App\Models\Absence;
use App\Models\FreeWish;
use App\Models\User;
use App\Regulations\Rulebook;
use App\Schedule\Holiday;
use App\Schedule\Holidays;
use App\Schedule\Schedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Die Freiwünsche eines Planungsmonats: Abgabefrist, Diensttage laut
 * Jahresplan, eingetragene Wünsche und wie viele noch möglich sind.
 */
final class WishMonth
{
    public readonly CarbonImmutable $first;

    public readonly Rulebook $rules;

    /** @var Collection<string, FreeWish> nach Datum */
    public readonly Collection $wishes;

    /** @var list<array{date: CarbonImmutable, plan: bool, weekend: bool, holiday: ?Holiday, absence: ?Absence, wish: ?FreeWish}> */
    public readonly array $days;

    /** @var list<CarbonImmutable> Planschichten des Monats, die auf BU-Tage fallen */
    public readonly array $blockedByBu;

    private function __construct(User $user, CarbonImmutable $month, public readonly CarbonImmutable $today)
    {
        $this->first = $month->startOfMonth();
        $last = $this->first->endOfMonth()->startOfDay();
        $this->rules = Rulebook::for($user);

        $this->wishes = $user->freeWishes()
            ->whereDate('date', '>=', $this->first->format('Y-m-d'))
            ->whereDate('date', '<=', $last->format('Y-m-d'))
            ->orderBy('date')
            ->get()
            ->keyBy(fn (FreeWish $wish) => $wish->date->format('Y-m-d'));

        $schedule = Schedule::for($user);
        $holidays = Holidays::forYear($this->first->year, $this->rules->state(), config('workbuddy.defaults.special_days'), $this->rules->int('holiday_last_weekday'));
        $days = [];

        foreach ($schedule->days($this->first, $last) as $key => $day) {
            $plan = $schedule->ruleShiftOn($day->date) !== null;
            $wish = $this->wishes->get($key);

            // Zur Auswahl stehen die Diensttage des Jahresplans, dazu jeder Tag mit einem Wunsch.
            if (! $plan && ! $wish) {
                continue;
            }

            $days[] = [
                'date' => $day->date,
                'plan' => $plan,
                'weekend' => $day->date->isoWeekday() >= 6,
                'holiday' => $holidays[$key] ?? null,
                'absence' => $day->absence,
                'wish' => $wish,
            ];
        }

        $this->days = $days;
        $this->blockedByBu = VacationPlanner::for($user)->shiftsBlockedByBu($this->first);
    }

    public static function for(User $user, CarbonImmutable $month, ?CarbonImmutable $today = null): self
    {
        return new self($user, $month, ($today ?? CarbonImmutable::today())->startOfDay());
    }

    /** Der nächste Monat, für den die Abgabefrist noch läuft. */
    public static function planningMonth(Rulebook $rules, CarbonImmutable $today): CarbonImmutable
    {
        $ahead = max(1, $rules->int('wish_months_ahead'));
        $month = $today->startOfMonth()->addMonths($ahead);

        // Abgabe ist am Ersten. Danach ist der übernächste Monat dran.
        return $today->day > 1 ? $month->addMonth() : $month;
    }

    /** Letzter Tag der Abgabe: der Erste, so viele Monate vorher wie eingestellt. */
    public function deadline(): CarbonImmutable
    {
        return $this->first->subMonths(max(1, $this->rules->int('wish_months_ahead')));
    }

    /** Tage bis zur Abgabe; negativ: Frist vorbei. */
    public function daysLeft(): int
    {
        return (int) round($this->today->diffInDays($this->deadline(), false));
    }

    /** So viele Wünsche dieser Art sind im Monat möglich. Freiwunsch 1 schrumpft um Schichten, die auf BU-Tage fallen. */
    public function limit(string $kind): int
    {
        return $kind === 'fw1'
            ? max(0, $this->rules->int('free_wish_1_shifts') - count($this->blockedByBu))
            : $this->rules->int('free_wish_2_shifts');
    }

    /** Eingetragene Wünsche dieser Art, ohne abgelehnte. */
    public function used(string $kind): int
    {
        return $this->wishes->filter(fn (FreeWish $wish) => $wish->kind === $kind && $wish->counts())->count();
    }

    public function count(string $status): int
    {
        return $this->wishes->where('status', $status)->count();
    }

    /** Diensttage laut Jahresplan am Wochenende, ohne Wunsch und ohne Abwesenheit. */
    public function openWeekendShifts(): int
    {
        return count(array_filter($this->days, fn (array $day) => $day['plan'] && $day['weekend'] && ! $day['wish'] && ! $day['absence']));
    }
}
