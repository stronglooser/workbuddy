<?php

namespace App\Timesheet;

use App\Models\Mission;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Führt die Einsätze eines Zeitnachweises als eigene Datensätze, damit der
 * Rückblick sie zählen kann. Ein neu gelesener Nachweis gleicht nur die Zeiten
 * an; was der Benutzer zu einem Einsatz eingetragen hat, bleibt stehen.
 */
final class MissionLog
{
    public static function sync(User $user, Statement $statement): void
    {
        $shiftChange = MissionTimes::shiftChange($user);

        // Vorläufige Tage können sich noch ändern und bleiben außen vor.
        $days = array_filter($statement->days, fn (StatementDay $day) => ! $statement->isProvisionalOn($day->date));

        if ($days === []) {
            return;
        }

        DB::transaction(function () use ($user, $days, $shiftChange) {
            $stored = $user->missions()
                ->whereDate('date', '>=', array_key_first($days))
                ->whereDate('date', '<=', array_key_last($days))
                ->orderBy('starts_at')
                ->get()
                ->groupBy(fn (Mission $mission) => $mission->date->format('Y-m-d').'|'.$mission->kind);

            foreach ($days as $key => $day) {
                $spans = collect(MissionTimes::of($day, $shiftChange))->groupBy('kind');

                foreach (array_keys(Mission::KINDS) as $kind) {
                    $wanted = $spans->get($kind, collect())->values();
                    $known = $stored->get("{$key}|{$kind}", collect())->values();

                    // Erst, was auf die Minute gleich beginnt; der Rest der Reihe nach, damit Einträge an korrigierten Zeiten hängen bleiben.
                    foreach ($wanted as $index => $span) {
                        $match = $known->search(fn (Mission $mission) => $mission->starts_at->equalTo($span['start']));

                        if ($match !== false) {
                            $known->pull($match)->update(['ends_at' => $span['end']]);
                            $wanted->forget($index);
                        }
                    }

                    $known = $known->sortByDesc(fn (Mission $mission) => $mission->hasOwnEntries())->values();

                    foreach ($wanted as $span) {
                        $values = ['date' => $key, 'kind' => $kind, 'starts_at' => $span['start'], 'ends_at' => $span['end']];
                        $reuse = $known->shift();
                        $reuse ? $reuse->update($values) : $user->missions()->create($values);
                    }

                    // Was der Nachweis nicht mehr nennt, entfällt, außer der Benutzer hat dort etwas eingetragen.
                    $known->reject(fn (Mission $mission) => $mission->hasOwnEntries())->each->delete();
                }
            }
        });
    }
}
