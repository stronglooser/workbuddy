<?php

namespace App\Review;

use App\Models\Shift;
use App\Models\User;
use App\Schedule\Schedule;
use Carbon\CarbonImmutable;

/**
 * Die Einteilung in den Diensten eines Jahres für den Rückblick: wie oft welche
 * Wache, welches Fahrzeug, welche Funktion und welche Übung. Gezählt werden
 * Dienste, die stattfinden; ausgefallene und von Abwesenheit verdeckte nicht.
 */
final class DutyYear
{
    /**
     * @param  list<Shift>  $shifts  Dienste des Jahres mit Einteilung
     * @param  int  $open  Dienste bis heute, zu denen noch nichts eingetragen ist
     */
    private function __construct(public readonly int $year, private readonly array $shifts, public readonly int $open) {}

    public static function for(User $user, int $year): self
    {
        $today = CarbonImmutable::today();
        $shifts = [];
        $open = 0;

        foreach (Schedule::for($user)->days(CarbonImmutable::create($year, 1, 1), CarbonImmutable::create($year, 12, 31)) as $day) {
            // Nebendienste wie Winterdienst haben keine Einteilung.
            foreach ($day->dutyShifts() as $shift) {
                if ($shift->record?->hasDetails()) {
                    $shifts[] = $shift->record;
                } elseif ($day->date->lessThanOrEqualTo($today)) {
                    $open++;
                }
            }
        }

        return new self($year, $shifts, $open);
    }

    /** Dienste mit Einteilung. */
    public function count(): int
    {
        return count($this->shifts);
    }

    /**
     * Wie oft welche Wache (station), welches Fahrzeug (vehicle) oder welche Funktion (role), häufigstes zuerst.
     *
     * @return array<string, int>
     */
    public function frequency(string $field): array
    {
        $counts = collect($this->shifts)
            ->filter(fn (Shift $shift) => filled($shift->{$field}))
            ->countBy(fn (Shift $shift) => $shift->{$field})
            ->all();

        arsort($counts);

        return $counts;
    }

    /**
     * Übungen nach Art, häufigste zuerst.
     *
     * @return array<string, array{count: int, pa: int}>
     */
    public function exercises(): array
    {
        $counts = [];

        foreach ($this->shifts as $shift) {
            foreach ($shift->exerciseList() as $exercise) {
                $counts[$exercise['name']] ??= ['count' => 0, 'pa' => 0];
                $counts[$exercise['name']]['count']++;
                $counts[$exercise['name']]['pa'] += $exercise['pa'] ? 1 : 0;
            }
        }

        uasort($counts, fn (array $a, array $b) => $b['count'] <=> $a['count']);

        return $counts;
    }

    public function exerciseCount(): int
    {
        return array_sum(array_column($this->exercises(), 'count'));
    }

    /** Übungen unter Atemschutz. */
    public function paCount(): int
    {
        return array_sum(array_column($this->exercises(), 'pa'));
    }

    /**
     * Fahrzeug und Funktion je Diensttag, als Vorgabe für die Einsätze dieses Dienstes.
     *
     * @return array<string, array{vehicle: ?string, role: ?string}> Schlüssel Y-m-d
     */
    public function assignments(): array
    {
        $byDay = [];

        foreach ($this->shifts as $shift) {
            $key = $shift->date->format('Y-m-d');
            $byDay[$key] = [
                'vehicle' => ($byDay[$key]['vehicle'] ?? null) ?: $shift->vehicle,
                'role' => ($byDay[$key]['role'] ?? null) ?: $shift->role,
            ];
        }

        return $byDay;
    }
}
