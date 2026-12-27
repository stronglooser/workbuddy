<?php

namespace App\Review;

use App\Models\Mission;
use App\Models\Timesheet;
use App\Models\User;
use App\Timesheet\MissionTimes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Die Einsätze eines Jahres für den Rückblick: Anzahl, Dauer, Nachteinsätze,
 * Häufigkeit von Fahrzeug und Funktion, dazu Dienste mit verspätetem Ende.
 * Fahrzeug und Funktion gibt die Einteilung des Dienstes vor; ein eigener
 * Eintrag am Einsatz geht vor.
 * Ein Einsatz zählt in dem Monat, in dem sein Dienst begann.
 */
final class MissionYear
{
    /** @var Collection<int, Mission> Einsätze, nach Beginn sortiert */
    public readonly Collection $missions;

    /** @var Collection<int, Mission> Nachbesprechungen, nach Beginn sortiert */
    public readonly Collection $debriefs;

    /** @var list<array{date: CarbonImmutable, minutes: int, text: string}> Dienste, die wegen eines Einsatzes später endeten */
    public readonly array $lateEnds;

    /** @var array{0: string, 1: string} */
    public readonly array $night;

    /** @var array<string, array{vehicle: ?string, role: ?string}> Fahrzeug und Funktion je Diensttag */
    private readonly array $assignments;

    private function __construct(public readonly int $year, Collection $records, array $lateEnds, public readonly DutyYear $duty)
    {
        $this->assignments = $duty->assignments();
        $this->missions = $records->where('kind', Mission::KIND_MISSION)->values();
        $this->debriefs = $records->where('kind', Mission::KIND_DEBRIEF)->values();
        $this->lateEnds = $lateEnds;
        $this->night = config('workbuddy.review.night');
    }

    public static function for(User $user, int $year): self
    {
        $records = $user->missions()
            ->whereDate('date', '>=', "{$year}-01-01")
            ->whereDate('date', '<=', "{$year}-12-31")
            ->orderBy('starts_at')
            ->get();

        $shiftChange = MissionTimes::shiftChange($user);
        $lateEnds = [];

        $timesheets = $user->timesheets()
            ->whereDate('month', '>=', "{$year}-01-01")
            ->whereDate('month', '<=', "{$year}-12-31")
            ->orderBy('month')
            ->get();

        foreach ($timesheets as $timesheet) {
            /** @var Timesheet $timesheet */
            $statement = $timesheet->statement();

            foreach ($statement->days as $day) {
                if (! $statement->isProvisionalOn($day->date) && ($late = MissionTimes::lateEnd($day, $shiftChange))) {
                    $lateEnds[] = ['date' => $day->date, 'minutes' => $late['minutes'], 'text' => MissionTimes::lateEndText($late)];
                }
            }
        }

        return new self($year, $records, $lateEnds, DutyYear::for($user, $year));
    }

    public function count(): int
    {
        return $this->missions->count();
    }

    public function minutes(): int
    {
        return $this->missions->sum(fn (Mission $mission) => $mission->minutes());
    }

    public function nightCount(): int
    {
        return $this->missions->filter(fn (Mission $mission) => $mission->startsAtNight($this->night))->count();
    }

    public function averageMinutes(): int
    {
        return $this->count() > 0 ? (int) round($this->minutes() / $this->count()) : 0;
    }

    public function longest(): ?Mission
    {
        return $this->missions->sortByDesc(fn (Mission $mission) => $mission->minutes())->first();
    }

    /** Dienste mit mindestens einem Einsatz. */
    public function shiftsWithMissions(): int
    {
        return $this->missions->unique(fn (Mission $mission) => $mission->date->format('Y-m-d'))->count();
    }

    /**
     * @return array<int, array{count: int, minutes: int, night: int, missions: Collection<int, Mission>, debriefs: Collection<int, Mission>}> Schlüssel 1 bis 12
     */
    public function months(): array
    {
        $months = [];

        for ($month = 1; $month <= 12; $month++) {
            $missions = $this->missions->filter(fn (Mission $mission) => $mission->date->month === $month)->values();

            $months[$month] = [
                'count' => $missions->count(),
                'minutes' => $missions->sum(fn (Mission $mission) => $mission->minutes()),
                'night' => $missions->filter(fn (Mission $mission) => $mission->startsAtNight($this->night))->count(),
                'missions' => $missions,
                'debriefs' => $this->debriefs->filter(fn (Mission $mission) => $mission->date->month === $month)->values(),
            ];
        }

        return $months;
    }

    /** Was der Dienst des Einsatzes für Fahrzeug (vehicle) oder Funktion (role) vorgibt. */
    public function inherited(Mission $mission, string $field): ?string
    {
        return $this->assignments[$mission->date->format('Y-m-d')][$field] ?? null;
    }

    /** Fahrzeug oder Funktion eines Einsatzes: der eigene Eintrag, sonst die Einteilung des Dienstes. */
    public function value(Mission $mission, string $field): ?string
    {
        return filled($mission->{$field}) ? $mission->{$field} : $this->inherited($mission, $field);
    }

    /**
     * Wie oft welches Fahrzeug oder welche Funktion bei Einsätzen, häufigstes zuerst.
     *
     * @return array<string, int>
     */
    public function frequency(string $field): array
    {
        $counts = $this->missions
            ->filter(fn (Mission $mission) => filled($this->value($mission, $field)))
            ->countBy(fn (Mission $mission) => $this->value($mission, $field))
            ->all();

        arsort($counts);

        return $counts;
    }

    /** Einsätze, bei denen Fahrzeug oder Funktion noch fehlen. */
    public function incomplete(): int
    {
        return $this->missions->filter(fn (Mission $mission) => blank($this->value($mission, 'vehicle')) || blank($this->value($mission, 'role')))->count();
    }
}
