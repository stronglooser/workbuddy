<?php

namespace App\Import;

use App\Models\Absence;
use App\Models\Shift;
use App\Models\ShiftType;
use App\Models\User;
use App\Schedule\Schedule;
use App\Schedule\WallClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Übernimmt Termine aus einer hochgeladenen Datei (Jahresübersicht aus
 * Supershift als PDF oder Kalenderdatei .ics) als Dienste und
 * Abwesenheiten. Die Datei liegt nur bis zur Übernahme auf dem Server.
 */
final class CalendarImport
{
    public const SKIP = 'skip';

    /** @var Collection<int, ShiftType>|null */
    private ?Collection $types = null;

    /** @var Collection<string, Collection<int, Shift>>|null */
    private ?Collection $storedShifts = null;

    /** @var Collection<int, Absence>|null */
    private ?Collection $storedAbsences = null;

    /** @param list<ImportedEvent> $events */
    private function __construct(private readonly User $user, private readonly array $events) {}

    /** Die zuletzt hochgeladene Datei des Benutzers, falls noch eine wartet. */
    public static function for(User $user): ?self
    {
        $content = Storage::disk('local')->get(self::path($user));

        if ($content === null) {
            return null;
        }

        try {
            return self::fromContent($user, $content);
        } catch (UnreadableCalendar) {
            return null;
        }
    }

    /** @throws UnreadableCalendar */
    public static function store(User $user, string $content): self
    {
        $import = self::fromContent($user, $content);
        Storage::disk('local')->put(self::path($user), $content);

        return $import;
    }

    public static function discard(User $user): void
    {
        Storage::disk('local')->delete(self::path($user));
    }

    /** @throws UnreadableCalendar */
    private static function fromContent(User $user, string $content): self
    {
        $events = SupershiftPdfReader::accepts($content)
            ? (new SupershiftPdfReader)->read($content)
            : (new IcsReader(config('app.timezone')))->read($content);

        if ($events === []) {
            throw new UnreadableCalendar('In der Datei stehen keine Termine.');
        }

        if (count($events) > config('workbuddy.import.max_events')) {
            throw new UnreadableCalendar('Die Datei enthält mehr als '.config('workbuddy.import.max_events').' Termine. Exportiere nur den Kalender mit deinen Diensten.');
        }

        return new self($user, $events);
    }

    private static function path(User $user): string
    {
        return "imports/{$user->id}.dat";
    }

    /** @return list<ImportedEvent> */
    public function events(): array
    {
        return $this->events;
    }

    /**
     * Termine nach Titel gebündelt, die häufigsten zuerst.
     *
     * @return list<array{key: string, title: string, color: ?string, events: list<ImportedEvent>}>
     */
    public function groups(): array
    {
        $groups = [];

        foreach ($this->events as $event) {
            $groups[$event->groupKey()] ??= ['key' => $event->groupKey(), 'title' => $event->title, 'color' => $event->color, 'events' => []];
            $groups[$event->groupKey()]['events'][] = $event;
        }

        $groups = array_values($groups);
        usort($groups, fn (array $a, array $b) => [count($b['events']), $a['title']] <=> [count($a['events']), $b['title']]);

        return $groups;
    }

    /**
     * Wohin ein Termin übernommen werden kann.
     *
     * @return array{types: array<string, string>, absences: array<string, string>}
     */
    public function targets(): array
    {
        $types = [];

        foreach ($this->types()->whereNull('archived_at') as $type) {
            $types["type:{$type->id}"] = $type->name;
        }

        $absences = [];

        foreach (Absence::TYPES as $key => $label) {
            $absences["absence:{$key}"] = $label;
        }

        return ['types' => $types, 'absences' => $absences];
    }

    /**
     * Vorschlag je Titel: passende Dienstart oder Abwesenheit, sonst nichts.
     *
     * @return array<string, string> Gruppenschlüssel => Ziel
     */
    public function guess(): array
    {
        $mapping = [];

        foreach ($this->groups() as $group) {
            if ($target = $this->guessFor($group['title'], $group['events'])) {
                $mapping[$group['key']] = $target;
            }
        }

        return $mapping;
    }

    /**
     * Was mit jedem Termin geschieht.
     *
     * @param  array<string, string>  $mapping  Gruppenschlüssel => Ziel
     * @param  array<string, string>  $overrides  Terminschlüssel => Ziel oder "skip"
     * @return array<string, array{target: ?string, exists: bool}> je Terminschlüssel
     */
    public function plan(array $mapping, array $overrides = []): array
    {
        $plan = [];

        foreach ($this->events as $event) {
            $target = $this->targetFor($event, $mapping, $overrides);
            $exists = false;

            if ($type = $this->typeOf($target)) {
                $exists = collect($this->pieces($event, $type))->every(fn (array $piece) => $this->shiftExists($event, $piece));
            } elseif ($absenceType = $this->absenceOf($target)) {
                $exists = $this->absenceExists($absenceType, $event->firstDay(), $event->lastDay());
            }

            $plan[$event->key()] = ['target' => $target, 'exists' => $exists];
        }

        return $plan;
    }

    /**
     * @param  array<string, string>  $mapping
     * @param  array<string, string>  $overrides
     * @return array{shifts: int, absences: int, existing: int}
     */
    public function summary(array $mapping, array $overrides = []): array
    {
        return $this->run($mapping, $overrides, false);
    }

    /**
     * Legt Dienste und Abwesenheiten an und verwirft die Datei.
     *
     * @param  array<string, string>  $mapping
     * @param  array<string, string>  $overrides
     * @return array{shifts: int, absences: int, existing: int}
     */
    public function apply(array $mapping, array $overrides = []): array
    {
        $result = DB::transaction(fn () => $this->run($mapping, $overrides, true));
        self::discard($this->user);

        return $result;
    }

    /**
     * @param  array<string, string>  $mapping
     * @param  array<string, string>  $overrides
     * @return array{shifts: int, absences: int, existing: int}
     */
    private function run(array $mapping, array $overrides, bool $write): array
    {
        $result = ['shifts' => 0, 'absences' => 0, 'existing' => 0];
        $schedule = Schedule::for($this->user);
        $ruleDays = [];
        $absences = [];

        foreach ($this->events as $event) {
            $target = $this->targetFor($event, $mapping, $overrides);

            if ($type = $this->typeOf($target)) {
                $created = false;

                foreach ($this->pieces($event, $type) as $piece) {
                    if ($this->shiftExists($event, $piece)) {
                        continue;
                    }

                    $created = true;
                    $result['shifts']++;
                    $day = $piece['date']->format('Y-m-d');

                    // Am Tag eines Regeldienstes ersetzt der Import den Regeldienst, statt daneben zu stehen.
                    $replacesRule = ! isset($ruleDays[$day])
                        && $schedule->ruleShiftOn($piece['date']) !== null
                        && ! $this->storedShifts()->get($day, collect())->contains('origin', Shift::ORIGIN_RULE);
                    $ruleDays[$day] = true;

                    if ($write) {
                        $shift = $this->user->shifts()->make([
                            'shift_type_id' => $type->id,
                            'date' => $piece['date'],
                            'starts_at' => $piece['start'],
                            'ends_at' => $piece['end'],
                            'credited_minutes' => $piece['credited'],
                            'origin' => $replacesRule ? Shift::ORIGIN_RULE : Shift::ORIGIN_IMPORT,
                            'note' => $this->note($event, $type->name),
                        ]);
                        $shift->source_uid = $event->key();
                        $shift->save();
                    }
                }

                $result['existing'] += $created ? 0 : 1;
            } elseif ($absenceType = $this->absenceOf($target)) {
                if ($this->absenceExists($absenceType, $event->firstDay(), $event->lastDay())) {
                    $result['existing']++;

                    continue;
                }

                $absences[$absenceType][] = [
                    'from' => $event->firstDay(),
                    'to' => $event->lastDay(),
                    'notes' => array_filter([$this->note($event, Absence::TYPES[$absenceType])]),
                ];
            }
        }

        foreach ($absences as $absenceType => $ranges) {
            foreach ($this->mergeRanges($ranges) as $range) {
                $result['absences']++;

                if ($write) {
                    $this->user->absences()->create([
                        'type' => $absenceType,
                        'starts_on' => $range['from'],
                        'ends_on' => $range['to'],
                        'note' => Str::limit(implode(' · ', array_unique($range['notes'])), 497) ?: null,
                    ]);
                }
            }
        }

        return $result;
    }

    /**
     * Die Dienste, die aus einem Termin entstehen: einer, bei ganztägigen
     * Terminen einer je Tag mit den üblichen Zeiten der Dienstart.
     *
     * @return list<array{date: CarbonImmutable, start: CarbonImmutable, end: CarbonImmutable, credited: int}>
     */
    private function pieces(ImportedEvent $event, ShiftType $type): array
    {
        if (! $event->allDay) {
            $minutes = $event->minutes();

            // Weicht die Dauer von der Dienstart ab, zählt bei voll angerechneten Diensten die Anwesenheit.
            $credited = $minutes !== $type->duration_minutes && $type->credited_minutes === $type->duration_minutes
                ? $minutes
                : $type->credited_minutes;

            return [['date' => $event->firstDay(), 'start' => $event->start, 'end' => $event->end, 'credited' => $credited]];
        }

        $pieces = [];

        for ($date = $event->firstDay(); $date->lte($event->lastDay()); $date = $date->addDay()) {
            [$start, $end] = WallClock::span($date, $type->starts_at, $type->duration_minutes);
            $pieces[] = ['date' => $date, 'start' => $start, 'end' => $end, 'credited' => $type->credited_minutes];
        }

        return $pieces;
    }

    /** @param array{date: CarbonImmutable, start: CarbonImmutable} $piece */
    private function shiftExists(ImportedEvent $event, array $piece): bool
    {
        return $this->storedShifts()->get($piece['date']->format('Y-m-d'), collect())->contains(
            fn (Shift $shift) => $shift->source_uid === $event->key()
                || $shift->starts_at->format('H:i') === $piece['start']->format('H:i'),
        );
    }

    private function absenceExists(string $type, CarbonImmutable $from, CarbonImmutable $to): bool
    {
        return $this->storedAbsences()->contains(
            fn (Absence $absence) => $absence->type === $type && $absence->covers($from) && $absence->covers($to),
        );
    }

    /**
     * Aufeinanderfolgende Tage derselben Art werden eine Abwesenheit.
     *
     * @param  list<array{from: CarbonImmutable, to: CarbonImmutable, notes: array<int, string>}>  $ranges
     * @return list<array{from: CarbonImmutable, to: CarbonImmutable, notes: array<int, string>}>
     */
    private function mergeRanges(array $ranges): array
    {
        usort($ranges, fn (array $a, array $b) => $a['from'] <=> $b['from']);
        $merged = [];

        foreach ($ranges as $range) {
            $last = array_key_last($merged);

            if ($last !== null && $range['from']->lte($merged[$last]['to']->addDay())) {
                $merged[$last]['to'] = $range['to']->max($merged[$last]['to']);
                $merged[$last]['notes'] = [...$merged[$last]['notes'], ...$range['notes']];
            } else {
                $merged[] = $range;
            }
        }

        return $merged;
    }

    /** Titel und Beschreibung des Termins als Notiz, ohne den Namen des Ziels zu wiederholen. */
    private function note(ImportedEvent $event, string $targetName): ?string
    {
        $parts = [];

        // Ein Symbol aus der PDF hat keinen eigenen Namen, der sich zu merken lohnt.
        if ($event->color === null && $this->normalize($event->title) !== $this->normalize($targetName)) {
            $parts[] = $event->title;
        }

        if ($event->description) {
            $parts[] = preg_replace('/\s+/u', ' ', $event->description);
        }

        return $parts ? Str::limit(implode(' · ', $parts), 497) : null;
    }

    /**
     * @param  array<string, string>  $mapping
     * @param  array<string, string>  $overrides
     */
    private function targetFor(ImportedEvent $event, array $mapping, array $overrides): ?string
    {
        $target = $overrides[$event->key()] ?? '';

        if ($target === '') {
            $target = $mapping[$event->groupKey()] ?? '';
        }

        return $this->typeOf($target) || $this->absenceOf($target) ? $target : null;
    }

    private function typeOf(?string $target): ?ShiftType
    {
        return $target !== null && preg_match('/^type:(\d+)$/', $target, $m)
            ? $this->types()->get((int) $m[1])
            : null;
    }

    private function absenceOf(?string $target): ?string
    {
        return $target !== null && preg_match('/^absence:([a-z]+)$/', $target, $m) && isset(Absence::TYPES[$m[1]])
            ? $m[1]
            : null;
    }

    /** @param list<ImportedEvent> $events */
    private function guessFor(string $title, array $events): ?string
    {
        $name = $this->normalize($title);
        $active = $this->types()->whereNull('archived_at');

        foreach ($active as $type) {
            if ($name === $this->normalize($type->name) || mb_strtolower(trim($title)) === mb_strtolower($type->short)) {
                return "type:{$type->id}";
            }
        }

        foreach (config('workbuddy.import.absence_keywords') as $absenceType => $keywords) {
            foreach ($keywords as $keyword) {
                if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($keyword, '/').'(?![\p{L}\p{N}])/iu', $title)) {
                    return "absence:{$absenceType}";
                }
            }
        }

        foreach ($active as $type) {
            $typeName = $this->normalize($type->name);

            if (mb_strlen($name) >= 3 && (str_contains($typeName, $name) || str_contains($name, $typeName))) {
                return "type:{$type->id}";
            }
        }

        // Kein passender Name: Dauert jeder Termin so lange wie genau eine Dienstart, ist sie gemeint.
        $durations = collect($events)->map(fn (ImportedEvent $e) => $e->allDay ? null : $e->minutes())->unique();

        if ($durations->count() === 1 && $durations->first() !== null) {
            $matching = $active->where('duration_minutes', $durations->first());

            if ($matching->count() === 1) {
                return "type:{$matching->first()->id}";
            }
        }

        return null;
    }

    private function normalize(string $text): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($text));
    }

    /** @return Collection<int, ShiftType> */
    private function types(): Collection
    {
        return $this->types ??= $this->user->shiftTypes()->get()->keyBy('id');
    }

    /** @return Collection<string, Collection<int, Shift>> gespeicherte Dienste im Zeitraum der Datei, je Tag */
    private function storedShifts(): Collection
    {
        if ($this->storedShifts === null) {
            $from = collect($this->events)->min(fn (ImportedEvent $e) => $e->firstDay());
            $to = collect($this->events)->max(fn (ImportedEvent $e) => $e->lastDay());

            $this->storedShifts = $this->user->shifts()
                ->whereDate('date', '>=', $from->format('Y-m-d'))
                ->whereDate('date', '<=', $to->format('Y-m-d'))
                ->get()
                ->groupBy(fn (Shift $shift) => $shift->date->format('Y-m-d'));
        }

        return $this->storedShifts;
    }

    /** @return Collection<int, Absence> */
    private function storedAbsences(): Collection
    {
        return $this->storedAbsences ??= $this->user->absences()->get();
    }
}
