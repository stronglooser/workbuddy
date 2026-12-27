<?php

namespace App\Livewire;

use App\Models\DutyOption;
use App\Models\Mission;
use App\Models\Shift;
use App\Models\User;
use App\Regulations\Rulebook;
use App\Schedule\Holidays;
use App\Schedule\PlannedShift;
use App\Schedule\Schedule;
use App\Schedule\WallClock;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

class ShiftCalendar extends Component
{
    #[Url(as: 'monat')]
    public string $month = '';

    #[Url(as: 'tag')]
    public ?string $selected = null;

    /** null: kein Formular, "new": neuer Dienst, sonst Schlüssel des bearbeiteten Dienstes. */
    public ?string $editing = null;

    public ?int $typeId = null;

    public string $start = '';

    public string $hours = '';

    public string $credited = '';

    public string $note = '';

    /** Schlüssel des Dienstes, dessen Einteilung gerade eingetragen wird. */
    public ?string $detailing = null;

    public string $station = '';

    public string $vehicle = '';

    public string $role = '';

    public string $remarks = '';

    /** @var list<string> Namen der angehakten Übungen */
    public array $exercises = [];

    /** @var list<string> Namen der Übungen unter Atemschutz */
    public array $underPa = [];

    /** Stammt die Vorbelegung vom letzten Dienst? */
    public bool $prefilled = false;

    public function mount(): void
    {
        if ($this->selected !== null && ! $this->validDate($this->selected)) {
            $this->selected = null;
        }

        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->month)) {
            $this->month = $this->selected ? substr($this->selected, 0, 7) : now()->format('Y-m');
        }

        if ($this->selected && request()->boolean('neu')) {
            $this->startAdd();
        }
    }

    public function previousMonth(): void
    {
        $this->showMonth($this->firstOfMonth()->subMonth());
    }

    public function nextMonth(): void
    {
        $this->showMonth($this->firstOfMonth()->addMonth());
    }

    public function goToToday(): void
    {
        $this->showMonth(CarbonImmutable::today());
        $this->selected = now()->format('Y-m-d');
    }

    public function selectDay(string $date): void
    {
        if (! $this->validDate($date)) {
            return;
        }

        $this->selected = $this->selected === $date ? null : $date;
        $this->resetForm();
    }

    public function showDay(string $date): void
    {
        if (! $this->validDate($date)) {
            return;
        }

        $this->month = substr($date, 0, 7);
        $this->selected = $date;
        $this->resetForm();
    }

    public function startAdd(): void
    {
        $this->selected ??= now()->format('Y-m-d');
        $this->resetForm();
        $this->editing = 'new';
        $this->typeId = $this->user()->shiftTypes()->active()->value('id');
        $this->updatedTypeId();
    }

    public function startEdit(string $key): void
    {
        $shift = $this->find($key);

        if (! $shift) {
            return;
        }

        $this->resetForm();
        $this->editing = $key;
        $this->typeId = $shift->type->id;
        $this->start = $shift->startsAt->format('H:i');
        $this->hours = $this->formatHours($shift->minutes());
        $this->credited = $this->formatHours($shift->credited());
        $this->note = (string) $shift->note();
    }

    /** Eine andere Dienstart bringt ihre üblichen Zeiten mit. */
    public function updatedTypeId(): void
    {
        $type = $this->typeId ? $this->user()->shiftTypes()->find($this->typeId) : null;

        if ($type) {
            $this->start = $type->starts_at;
            $this->hours = $this->formatHours($type->duration_minutes);
            $this->credited = $this->formatHours($type->credited_minutes);
        }
    }

    public function cancelForm(): void
    {
        $this->resetForm();
    }

    public function save(): void
    {
        if ($this->editing === null || $this->selected === null) {
            return;
        }

        $this->hours = str_replace(',', '.', trim($this->hours));
        $this->credited = str_replace(',', '.', trim($this->credited));

        $this->validate([
            'typeId' => ['required', Rule::exists('shift_types', 'id')->where('user_id', $this->user()->id)],
            'start' => ['required', 'date_format:H:i'],
            'hours' => ['required', 'numeric', 'min:0.25', 'max:72'],
            'credited' => ['required', 'numeric', 'min:0', 'max:72'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], [
            'typeId' => 'Dienstart',
            'start' => 'Beginn',
            'hours' => 'Dauer',
            'credited' => 'Angerechnet',
            'note' => 'Notiz',
        ]);

        $date = CarbonImmutable::parse($this->selected);
        [$startsAt, $endsAt] = WallClock::span($date, $this->start, (int) round(((float) $this->hours) * 60));

        $values = [
            'shift_type_id' => $this->typeId,
            'date' => $date,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'credited_minutes' => (int) round(((float) $this->credited) * 60),
            'note' => trim($this->note) ?: null,
        ];

        if ($this->editing === 'new') {
            $this->user()->shifts()->create($values + ['origin' => Shift::ORIGIN_MANUAL]);
        } elseif ($shift = $this->find($this->editing)) {
            if ($shift->record) {
                $shift->record->update($values);
            } else {
                // Geänderter Regeldienst: ein eigener Datensatz ersetzt ihn an diesem Tag.
                $this->user()->shifts()->create($values + ['origin' => Shift::ORIGIN_RULE]);
            }
        }

        $this->resetForm();
    }

    /** Einteilung eintragen: Wache, Fahrzeug, Funktion, Besonderheiten und Übungen dieses Dienstes. */
    public function startDetails(string $key): void
    {
        $shift = $this->find($key);

        if (! $shift || ! $shift->isActive()) {
            return;
        }

        $this->resetForm();
        $this->detailing = $key;
        $record = $shift->record;

        if ($record?->hasDetails()) {
            $this->station = (string) $record->station;
            $this->vehicle = (string) $record->vehicle;
            $this->role = (string) $record->role;
            $this->remarks = (string) $record->remarks;
            $this->exercises = array_column($record->exerciseList(), 'name');
            $this->underPa = array_column(array_filter($record->exerciseList(), fn (array $exercise) => $exercise['pa']), 'name');

            return;
        }

        // Meist bleibt die Einteilung von Dienst zu Dienst gleich: der letzte Dienst davor gibt sie vor.
        $last = $this->user()->shifts()
            ->whereDate('date', '<', $shift->date->format('Y-m-d'))
            ->where('status', '!=', Shift::STATUS_CANCELLED)
            ->where(fn ($query) => $query->whereNotNull('station')->orWhereNotNull('vehicle')->orWhereNotNull('role'))
            ->orderByDesc('date')
            ->first();

        if ($last) {
            $this->station = (string) $last->station;
            $this->vehicle = (string) $last->vehicle;
            $this->role = (string) $last->role;
            $this->prefilled = true;
        }
    }

    public function saveDetails(): void
    {
        $shift = $this->detailing ? $this->find($this->detailing) : null;

        if (! $shift || ! $shift->isActive()) {
            $this->resetForm();

            return;
        }

        $this->validate([
            'station' => ['nullable', 'string', 'max:60'],
            'vehicle' => ['nullable', 'string', 'max:60'],
            'role' => ['nullable', 'string', 'max:60'],
            'remarks' => ['nullable', 'string', 'max:500'],
            'exercises' => ['array', 'max:30'],
            'exercises.*' => ['string', 'max:60'],
            'underPa' => ['array', 'max:30'],
            'underPa.*' => ['string', 'max:60'],
        ], [], [
            'station' => 'Wache',
            'vehicle' => 'Fahrzeug',
            'role' => 'Funktion',
            'remarks' => 'Besonderheiten',
            'exercises' => 'Übungen',
        ]);

        // Ein Haken bei „unter PA" zählt die Übung mit, auch ohne eigenen Haken.
        $names = array_values(array_unique(array_filter(array_map('trim', [...$this->exercises, ...$this->underPa]))));
        $exercises = array_map(fn (string $name) => ['name' => $name, 'pa' => in_array($name, $this->underPa, true)], $names);

        $values = [
            'station' => trim($this->station) ?: null,
            'vehicle' => trim($this->vehicle) ?: null,
            'role' => trim($this->role) ?: null,
            'remarks' => trim($this->remarks) ?: null,
            'exercises' => $exercises ?: null,
        ];

        if ($shift->record) {
            $shift->record->update($values);
        } elseif (array_filter($values)) {
            // Regeldienst ohne Datensatz: Mit der Einteilung bekommt der Tag einen eigenen.
            $this->user()->shifts()->create($values + [
                'shift_type_id' => $shift->type->id,
                'date' => $shift->date,
                'starts_at' => $shift->startsAt,
                'ends_at' => $shift->endsAt,
                'credited_minutes' => $shift->credited(),
                'origin' => Shift::ORIGIN_RULE,
            ]);
        }

        $this->resetForm();
    }

    /** Möglichen Diensttag mit den üblichen Zeiten als Dienst übernehmen. */
    public function confirmShift(string $key): void
    {
        $shift = $this->find($key);

        if ($shift && $shift->isPossible() && ! $shift->record) {
            $this->user()->shifts()->create([
                'shift_type_id' => $shift->type->id,
                'date' => $shift->date,
                'starts_at' => $shift->startsAt,
                'ends_at' => $shift->endsAt,
                'credited_minutes' => $shift->credited(),
                'origin' => Shift::ORIGIN_RULE,
            ]);
        }

        $this->resetForm();
    }

    /**
     * Dienst fällt aus: eigene Dienste und bestätigte mögliche Dienste werden
     * gelöscht, feste Regeldienste als entfallen markiert.
     */
    public function cancelShift(string $key): void
    {
        $shift = $this->find($key);

        if (! $shift || $shift->isPossible()) {
            return;
        }

        $byRule = Schedule::for($this->user())->ruleShiftOn($shift->date);

        if (! $shift->fromRule() || ($shift->record && ($byRule === null || $byRule->isPossible()))) {
            $shift->record?->delete();
        } elseif ($shift->record) {
            $shift->record->update(['status' => Shift::STATUS_CANCELLED]);
        } else {
            $this->user()->shifts()->create([
                'shift_type_id' => $shift->type->id,
                'date' => $shift->date,
                'starts_at' => $shift->startsAt,
                'ends_at' => $shift->endsAt,
                'credited_minutes' => $shift->credited(),
                'origin' => Shift::ORIGIN_RULE,
                'status' => Shift::STATUS_CANCELLED,
            ]);
        }

        $this->resetForm();
    }

    /** Zurück zur Rotationsregel: die Abweichung dieses Tages wird verworfen. */
    public function restoreRule(string $key): void
    {
        $shift = $this->find($key);

        if ($shift?->record && $shift->fromRule()) {
            $shift->record->delete();
        }

        $this->resetForm();
    }

    /**
     * Der Jahresdienstplan weicht an diesem Tag vom Muster ab: zusätzlicher
     * Plantag (true) oder kein Plantag (false).
     */
    public function setPlanDay(bool $duty): void
    {
        if ($this->selected === null) {
            return;
        }

        $date = CarbonImmutable::parse($this->selected);
        $schedule = Schedule::for($this->user());
        $rule = $schedule->planRuleOn($date);
        $typeId = null;

        if ($duty) {
            // Die Dienstart des Musters, sonst der 24-Stunden-Dienst der Vorbelegung.
            $typeId = collect($rule?->pattern)->filter()->first()
                ?? $this->user()->shiftTypes()->active()->orderByRaw("case when `key` = '24h' then 0 else 1 end")->value('id');

            if ($typeId === null) {
                return;
            }
        }

        // Entspricht der Wunsch dem Muster, braucht es keine Ausnahme.
        if (($rule?->shiftTypeIdOn($date) !== null) === $duty) {
            $this->user()->planExceptions()->whereDate('date', $this->selected)->delete();
        } else {
            $exception = $this->user()->planExceptions()->whereDate('date', $this->selected)->first()
                ?? $this->user()->planExceptions()->make(['date' => $date]);
            $exception->shift_type_id = $typeId;
            $exception->save();
        }

        $this->resetForm();
    }

    public function render(): View
    {
        $first = $this->firstOfMonth();
        $last = $first->endOfMonth()->startOfDay();
        $schedule = Schedule::for($this->user());
        $now = CarbonImmutable::now();

        $days = $schedule->days($first->startOfWeek(), $last->endOfWeek()->startOfDay());
        $monthShifts = [];
        $possibleCount = 0;
        $sideCount = 0;

        foreach ($days as $day) {
            if ($day->date->isSameMonth($first)) {
                // Nebendienste wie Winterdienst zählen nicht als Dienst.
                array_push($monthShifts, ...$day->dutyShifts());
                $sideCount += $day->hasOnlySideShift() ? 1 : 0;
                $possibleCount += $day->isPossible() ? 1 : 0;
            }
        }

        $rules = Rulebook::for($this->user());
        $holidays = [];

        foreach (array_unique([$first->startOfWeek()->year, $first->year, $last->endOfWeek()->year]) as $year) {
            $holidays += Holidays::forYear($year, $rules->state(), config('workbuddy.defaults.special_days'), $rules->int('holiday_last_weekday'));
        }

        $selectedDate = $this->selected ? CarbonImmutable::parse($this->selected) : null;

        return view('livewire.shift-calendar', [
            'provisional' => (bool) $schedule->planRuleOn($last)?->isProvisionalOn($last),
            'planDuty' => $selectedDate ? $schedule->planShiftOn($selectedDate) !== null : false,
            'planException' => $selectedDate ? $schedule->exceptionOn($selectedDate) !== null : false,
            'holidays' => $holidays,
            'wishes' => $this->user()->freeWishes()
                ->whereDate('date', '>=', $first->format('Y-m-d'))
                ->whereDate('date', '<=', $last->format('Y-m-d'))
                ->get()
                ->keyBy(fn ($wish) => $wish->date->format('Y-m-d')),
            // Einsätze je Diensttag; Nachbesprechungen zählen wie im Rückblick nicht mit.
            'missions' => $this->user()->missions()
                ->where('kind', Mission::KIND_MISSION)
                ->whereDate('date', '>=', $first->format('Y-m-d'))
                ->whereDate('date', '<=', $last->format('Y-m-d'))
                ->get()
                ->countBy(fn (Mission $mission) => $mission->date->format('Y-m-d')),
            'holidayMinutes' => $rules->minutes('holiday_credit_hours'),
            'first' => $first,
            'today' => $now->startOfDay(),
            'days' => $days,
            'monthCount' => count($monthShifts),
            'possibleCount' => $possibleCount,
            'sideCount' => $sideCount,
            'monthMinutes' => array_sum(array_map(fn (PlannedShift $s) => $s->credited(), $monthShifts)),
            'selectedDay' => $this->selected ? $schedule->day(CarbonImmutable::parse($this->selected)) : null,
            'upcoming' => $schedule->upcoming($now, 5),
            'types' => $this->user()->shiftTypes()->active()->get(),
            'lists' => $this->detailing !== null ? DutyOption::listsFor($this->user()) : [],
        ]);
    }

    private function find(string $key): ?PlannedShift
    {
        if ($this->selected === null) {
            return null;
        }

        $day = Schedule::for($this->user())->day(CarbonImmutable::parse($this->selected));

        foreach ($day->shifts as $shift) {
            if ($shift->key() === $key) {
                return $shift;
            }
        }

        return null;
    }

    private function showMonth(CarbonImmutable $date): void
    {
        $this->month = $date->format('Y-m');
        $this->selected = null;
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset('editing', 'typeId', 'start', 'hours', 'credited', 'note', 'detailing', 'station', 'vehicle', 'role', 'remarks', 'exercises', 'underPa', 'prefilled');
        $this->resetValidation();
    }

    private function firstOfMonth(): CarbonImmutable
    {
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->month)
            ? CarbonImmutable::parse($this->month.'-01')
            : CarbonImmutable::today()->startOfMonth();
    }

    private function validDate(string $date): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
    }

    private function formatHours(int $minutes): string
    {
        return rtrim(rtrim(number_format($minutes / 60, 2, '.', ''), '0'), '.');
    }

    private function user(): User
    {
        return Auth::user();
    }
}
