<?php

namespace App\Timesheet;

use App\Models\Absence;
use App\Models\FreeWish;
use App\Models\Shift;
use App\Models\ShiftType;
use App\Models\User;
use App\Regulations\Rulebook;
use App\Schedule\Holidays;
use App\Schedule\Schedule;
use App\Schedule\WallClock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Nutzt den Zeitnachweis als Quelle: schlägt vor, was daraus in die App
 * übernommen werden kann, und legt nur an, was ausgewählt wurde. Neues wird
 * angelegt; vorhandene Einträge ändert nur, wer das ausdrücklich ankreuzt.
 */
final class Adoption
{
    /** @var list<Proposal>|null */
    private ?array $proposals = null;

    private function __construct(private readonly User $user, private readonly Statement $statement) {}

    public static function for(User $user, Statement $statement): self
    {
        return new self($user, $statement);
    }

    /** @return list<Proposal> nach Tag sortiert */
    public function proposals(): array
    {
        if ($this->proposals !== null) {
            return $this->proposals;
        }

        // Aus einem lückenhaft gelesenen Nachweis wird nichts übernommen: Was fehlt, sähe sonst wie frei aus.
        if (! $this->statement->isComplete()) {
            return $this->proposals = [];
        }

        // Vorläufige und noch nicht gebuchte Tage bleiben außen vor.
        $days = array_filter(
            $this->statement->days,
            fn (StatementDay $day) => ! $this->statement->isProvisionalOn($day->date),
        );

        $proposals = [...$this->shifts($days), ...$this->absences($days), ...$this->wishes($days)];
        usort($proposals, fn (Proposal $a, Proposal $b) => [$a->date, $a->key] <=> [$b->date, $b->key]);

        return $this->proposals = $proposals;
    }

    /**
     * Übernimmt die ausgewählten Vorschläge.
     *
     * @param  list<string>  $keys
     * @param  array<string, int|string>  $types  bei Vorschlägen mit Auswahl: Schlüssel => gewählte Dienstart
     * @return array{created: int, changed: int}
     */
    public function apply(array $keys, array $types = []): array
    {
        $allowed = $this->user->shiftTypes()->active()->pluck('id')->all();

        $result = ['created' => 0, 'changed' => 0];

        DB::transaction(function () use ($keys, $types, $allowed, &$result) {
            foreach ($this->proposals() as $proposal) {
                if (! in_array($proposal->key, $keys, true)) {
                    continue;
                }

                $data = $proposal->data;

                if ($proposal->choice && in_array((int) ($types[$proposal->key] ?? 0), $allowed, true)) {
                    $data['shift_type_id'] = (int) $types[$proposal->key];
                }

                match ($proposal->target) {
                    'shift' => $this->writeShift($data),
                    'absence' => $this->writeAbsence($proposal->data),
                    'wish' => $this->user->freeWishes()->updateOrCreate(['date' => $proposal->data['date']], $proposal->data),
                };

                $result[$proposal->changes ? 'changed' : 'created']++;
            }
        });

        $this->proposals = null;

        return $result;
    }

    /**
     * @param  array<string, StatementDay>  $days
     * @return list<Proposal>
     */
    private function shifts(array $days): array
    {
        $proposals = [];
        $types = $this->user->shiftTypes()->get();
        $schedule = Schedule::for($this->user);
        $stored = $this->user->shifts()
            ->whereDate('date', '>=', $this->statement->from->format('Y-m-d'))
            ->whereDate('date', '<=', $this->statement->to->format('Y-m-d'))
            ->get()
            ->groupBy(fn (Shift $shift) => $shift->date->format('Y-m-d'));

        // Feiertage tragen ihren Namen als Bezeichnung und Stunden ohne Dienst: kein Vorschlag.
        $holidays = Holidays::forYear($this->statement->from->year, Rulebook::for($this->user)->state(), config('workbuddy.defaults.special_days'));

        foreach ($days as $key => $day) {
            $kind = Check::kindOf($day, isset($holidays[$key]));
            $deployment = Check::deploymentOf($day);
            $type = $this->typeFor($day, $kind, $deployment['type'] ?? null, $types);

            // Ein Einsatz außerhalb des Dienstplans hat keine Buchung aufs Jahreskonto, ein Dienst schon.
            // Unbekannte Bezeichnung mit Stunden: Der Benutzer wählt die Dienstart, Zeiten und Stunden kommen aus dem Nachweis.
            $choice = $kind === 'other' && $day->creditedMinutes() > 0 && $deployment === null;

            // Rufbereitschaft ohne Einsatz: ein Nebendienst mit den Zeiten der Bereitschaft, ohne Stunden.
            $onCall = $kind === 'oncall';

            if ($onCall) {
                $type = $types->firstWhere('key', config('workbuddy.timesheet.oncall_type'));
            }

            if (! $type || ! ($onCall || $choice || in_array($kind, Check::WORKING, true)) || (! $onCall && $deployment === null && $day->value('credit') === null)) {
                continue;
            }

            [$from, $to] = $deployment ? [$deployment['from'], $deployment['to']] : [$day->from, $day->to];

            if ($kind !== 'standby' && $from && $to && ! ($from === '00:00' && $to === '00:00')) {
                [$start] = WallClock::span($day->date, $from, 0);
                [$end] = WallClock::span($day->date, $to, 0);
                // Der Nachweis nennt nur Uhrzeiten: Das Ende liegt an dem Tag, der zur Dauer der Dienstart passt.
                $next = $end->addDay();
                $planned = $deployment || $onCall ? WallClock::minutesBetween($start, $end) : $type->duration_minutes;
                $sameDay = $end->gt($start) && abs(WallClock::minutesBetween($start, $end) - $planned) <= abs(WallClock::minutesBetween($start, $next) - $planned);
                $end = $sameDay ? $end : $next;
            } else {
                [$start, $end] = WallClock::span($day->date, $type->starts_at, $type->duration_minutes);
            }

            $values = [
                'shift_type_id' => $type->id,
                'date' => $day->date->format('Y-m-d'),
                'starts_at' => $start,
                'ends_at' => $end,
                'credited_minutes' => $day->creditedMinutes(),
                'status' => Shift::STATUS_WORKED,
            ];

            $time = $kind !== 'standby' ? "{$start->format('H:i')} bis {$end->format('H:i')} Uhr, " : '';
            $detail = $time.'angerechnet '.ShiftType::formatDuration($values['credited_minutes']);
            $missions = $this->missions($day);

            $records = $stored->get($key, collect());
            $active = $records->first(fn (Shift $shift) => $shift->status !== Shift::STATUS_CANCELLED);

            if ($active) {
                $same = ($choice || $active->shift_type_id === $type->id)
                    && $active->starts_at->equalTo($start)
                    && $active->ends_at->equalTo($end)
                    && $active->credited_minutes === $values['credited_minutes'];

                if (! $same) {
                    $was = "{$active->starts_at->format('H:i')} bis {$active->ends_at->format('H:i')} Uhr, angerechnet ".ShiftType::formatDuration($active->credited_minutes);
                    $proposals[] = new Proposal("dienst-{$key}", $day->date, 'shift', true, "{$type->name} angleichen", "{$detail}. Bisher: {$was}.", $values + ['id' => $active->id, 'missions' => $missions]);
                }

                continue;
            }

            // Am Tag eines Regeldienstes ersetzt der Eintrag den Regeldienst, statt daneben zu stehen.
            $replacesRule = $schedule->ruleShiftOn($day->date) !== null && ! $records->contains('origin', Shift::ORIGIN_RULE);

            $title = $choice ? "„{$day->text}“ als Dienst eintragen" : "{$type->name} eintragen";

            $proposals[] = new Proposal("dienst-{$key}", $day->date, 'shift', false, $title, $detail.($missions ? ", {$missions}" : '').'.', $values + [
                'origin' => $replacesRule ? Shift::ORIGIN_RULE : Shift::ORIGIN_IMPORT,
                'missions' => $missions,
            ], $choice);
        }

        return $proposals;
    }

    /**
     * Urlaub, Krankheit und BU-Tage: Tage am Stück werden eine Abwesenheit.
     *
     * @param  array<string, StatementDay>  $days
     * @return list<Proposal>
     */
    private function absences(array $days): array
    {
        $proposals = [];
        $existing = $this->user->absences()->counting()->get();
        $shiftMinutes = Rulebook::for($this->user)->minutes('shift_credit_hours');
        $runs = [];

        foreach ($days as $day) {
            $type = Check::ABSENCES[Check::kindOf($day)] ?? null;

            // Was in der App schon so eingetragen ist, braucht keinen Vorschlag.
            if ($type === null || $existing->contains(fn (Absence $a) => $a->type === $type && $a->covers($day->date))) {
                continue;
            }

            $last = array_key_last($runs);

            if ($last !== null && $runs[$last]['type'] === $type && end($runs[$last]['days'])->date->addDay()->equalTo($day->date)) {
                $runs[$last]['days'][] = $day;
            } else {
                $runs[] = ['type' => $type, 'days' => [$day]];
            }
        }

        foreach ($runs as $run) {
            $first = $run['days'][0]->date;
            $last = end($run['days'])->date;
            $label = Absence::TYPES[$run['type']];
            $span = $first->equalTo($last) ? "am {$first->isoFormat('D. MMMM')}" : "vom {$first->isoFormat('D. MMMM')} bis {$last->isoFormat('D. MMMM')}";
            $data = ['type' => $run['type'], 'status' => Absence::STATUS_APPROVED, 'starts_on' => $first->format('Y-m-d'), 'ends_on' => $last->format('Y-m-d')];
            $detail = $span;

            if ($run['type'] === 'urlaub') {
                // Jeder Urlaubstag, an dem der Nachweis etwas anrechnet, ist eine Urlaubsschicht.
                $data['units'] = count(array_filter($run['days'], fn (StatementDay $day) => $day->creditedMinutes() > 0));
                $detail .= ', '.($data['units'] === 1 ? '1 Urlaubsschicht' : "{$data['units']} Urlaubsschichten");
            } elseif ($run['type'] === 'krank' && $shiftMinutes > 0) {
                // Krankheit zählt wie eingeteilt, auch mit Tagesdiensten: Die Stunden des Nachweises in Schichten.
                $minutes = array_sum(array_map(fn (StatementDay $day) => $day->creditedMinutes(), $run['days']));
                $data['units'] = (int) round($minutes / $shiftMinutes);
                $detail .= ', angerechnet '.ShiftType::formatDuration($minutes);
            }

            $proposals[] = new Proposal("abwesenheit-{$first->format('Y-m-d')}", $first, 'absence', false, "{$label} eintragen", $detail.'.', $data);
        }

        return $proposals;
    }

    /**
     * @param  array<string, StatementDay>  $days
     * @return list<Proposal>
     */
    private function wishes(array $days): array
    {
        $proposals = [];
        $existing = $this->user->freeWishes()->get()->keyBy(fn (FreeWish $wish) => $wish->date->format('Y-m-d'));

        foreach ($days as $key => $day) {
            $kind = Check::WISHES[Check::kindOf($day)] ?? null;
            $wish = $existing->get($key);

            if ($kind === null || ($wish && $wish->kind === $kind && $wish->status === Absence::STATUS_APPROVED)) {
                continue;
            }

            $label = FreeWish::KINDS[$kind];
            $data = ['date' => $day->date->format('Y-m-d'), 'kind' => $kind, 'status' => Absence::STATUS_APPROVED];

            $proposals[] = $wish
                ? new Proposal("wunsch-{$key}", $day->date, 'wish', true, "{$label} angleichen", "Genehmigt laut Nachweis. Bisher: {$wish->label()}, {$wish->statusLabel()}.", $data)
                : new Proposal("wunsch-{$key}", $day->date, 'wish', false, "{$label} eintragen", 'Genehmigt laut Nachweis.', $data);
        }

        return $proposals;
    }

    /** @param array<string, mixed> $data */
    private function writeAbsence(array $data): void
    {
        $id = $data['id'] ?? null;
        unset($data['id']);

        $id !== null
            ? $this->user->absences()->findOrFail($id)->update($data)
            : $this->user->absences()->create($data);
    }

    /** @param array<string, mixed> $data */
    private function writeShift(array $data): void
    {
        $missions = $data['missions'];
        $id = $data['id'] ?? null;
        unset($data['missions'], $data['id']);

        if ($id !== null) {
            $shift = $this->user->shifts()->findOrFail($id);
            $shift->fill($data);
        } else {
            $shift = $this->user->shifts()->make($data);
            $shift->source_uid = 'zeitnachweis-'.$data['date'];
        }

        if ($missions && ! str_contains((string) $shift->note, $missions)) {
            $shift->note = Str::limit(trim($shift->note.' '.$missions), 497);
        }

        $shift->save();
    }

    /**
     * Die Dienstart eines Tages: aus dem Einsatz, sonst aus dem Kürzel des Plans.
     * Wer am Verfügertag gebraucht wurde, steht als „anwesend" im Nachweis und bekommt die Dienstart für den angetretenen Dienst.
     * Sagt das Kürzel nichts, entscheidet die angerechnete Zeit.
     *
     * @param  Collection<int, ShiftType>  $types
     */
    private function typeFor(StatementDay $day, string $kind, ?string $deployment, Collection $types): ?ShiftType
    {
        $key = $deployment ?? config('workbuddy.timesheet.kind_types')[$kind] ?? config('workbuddy.timesheet.plan_types')[$day->plan] ?? null;

        if ($deployment === null && $kind === 'work') {
            $key = config('workbuddy.timesheet.called_types')[$key] ?? $key;
        }

        if ($key !== null) {
            return $types->firstWhere('key', $key);
        }

        if (! in_array($kind, ['work', 'other'], true) || $day->value('credit') === null) {
            return null;
        }

        $active = $types->filter(fn (ShiftType $type) => $type->archived_at === null && $type->account === ShiftType::ACCOUNT_YEAR)->sortBy('sort');

        return $active->firstWhere('credited_minutes', $day->creditedMinutes())
            // Bei unbekannter Bezeichnung wählt der Benutzer die Art; das ist nur die Vorauswahl.
            ?? ($kind === 'other' ? $active->first() : null);
    }

    /** Einsätze und weitere Tätigkeiten des Tages als Notiz. */
    private function missions(StatementDay $day): ?string
    {
        $parts = [];

        if ($day->missions !== []) {
            $times = array_map(fn (array $mission) => "{$mission[0]} bis {$mission[1]}", $day->missions);
            $parts[] = (count($times) === 1 ? 'Einsatz ' : 'Einsätze ').implode(', ', $times);
        }

        foreach (config('workbuddy.timesheet.activities') as $word => $name) {
            foreach ($day->detailsNamed([$word]) as $detail) {
                $parts[] = "{$name} {$detail[1]} bis {$detail[2]}";
            }
        }

        return $parts === [] ? null : implode(', ', $parts);
    }
}
