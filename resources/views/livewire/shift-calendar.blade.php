@php use App\Models\ShiftType; @endphp
<div class="flex flex-col gap-3.5">
    <header class="flex items-center gap-2">
        <div class="mr-auto flex flex-col gap-1">
            <h1>{{ $first->isoFormat($first->year === $today->year ? 'MMMM' : 'MMMM YYYY') }}</h1>
            <p class="text-[15px] text-muted">{{ $monthCount }} {{ $monthCount === 1 ? 'Dienst' : 'Dienste' }} · {{ ShiftType::formatDuration($monthMinutes) }}<span class="sr-only"> angerechnet</span></p>
        </div>
        <button type="button" wire:click="previousMonth" class="icon-btn" aria-label="Vorheriger Monat">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5 L8 12 L15 19"/></svg>
        </button>
        <button type="button" wire:click="nextMonth" class="icon-btn" aria-label="Nächster Monat">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5 L16 12 L9 19"/></svg>
        </button>
        <button type="button" wire:click="startAdd" class="icon-btn-accent" aria-label="Dienst eintragen">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5 V19 M5 12 H19"/></svg>
        </button>
    </header>

    <section aria-label="Kalender {{ $first->isoFormat('MMMM YYYY') }}" class="card flex flex-col gap-3 p-4!">
        <div class="fade grid grid-cols-7 justify-items-center gap-y-1.5" wire:key="grid-{{ $first->format('Y-m') }}">
            @foreach (['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'] as $weekday)
                <span class="text-[13px] text-muted">{{ $weekday }}</span>
            @endforeach

            @foreach ($days as $key => $day)
                @if (! $day->date->isSameMonth($first))
                    <span></span>
                    @continue
                @endif
                @php
                    $cancelledOnly = $day->shifts !== [] && ! $day->hasActiveShift() && ! $day->absence && ! $day->isPossible();
                    $classes = match (true) {
                        $day->hasDutyShift() => 'day-shift',
                        $day->absence?->type === 'fortbildung' => 'day-course',
                        $day->absence !== null => 'day-absence',
                        $day->hasOnlyQuietSideShift() => 'day-side day-side-quiet',
                        $day->hasOnlySideShift() => 'day-side',
                        $day->isPossible() => 'day-possible',
                        $cancelledOnly => 'day-cancelled',
                        default => '',
                    };
                    $label = $day->date->isoFormat('dddd, D. MMMM')
                        .($day->hasDutyShift() ? ', Dienst' : '')
                        .($day->hasOnlySideShift() ? ', '.$day->activeShifts()[0]->type->name : '')
                        .($day->absence ? ', '.$day->absence->label() : '')
                        .($day->isPossible() ? ', möglicher Dienst' : '')
                        .($cancelledOnly ? ', Dienst entfällt' : '')
                        .(isset($missions[$key]) ? ', '.($missions[$key] === 1 ? '1 Einsatz' : "{$missions[$key]} Einsätze") : '')
                        .(isset($holidays[$key]) ? ', '.$holidays[$key]->name : '')
                        .(isset($wishes[$key]) ? ', '.$wishes[$key]->label().' '.mb_strtolower($wishes[$key]->statusLabel()) : '');
                @endphp
                <button type="button" wire:click="selectDay('{{ $key }}')" wire:key="day-{{ $key }}"
                        aria-label="{{ $label }}" @if ($selected === $key) aria-pressed="true" @endif
                        class="day cursor-pointer {{ $classes }} {{ $day->date->equalTo($today) ? 'day-today' : '' }} {{ $selected === $key ? 'day-selected' : '' }} {{ isset($missions[$key]) ? 'day-mission' : '' }} {{ isset($holidays[$key]) ? 'day-holiday' : '' }} {{ isset($wishes[$key]) ? 'day-wish' : '' }}">
                    {{ $day->date->day }}
                </button>
            @endforeach
        </div>

        <div class="flex flex-wrap justify-between gap-x-2 gap-y-1 pt-0.5 text-xs text-muted">
            <span class="inline-flex items-center gap-1.5"><span class="size-3.5 rounded-full bg-brand"></span>Dienst</span>
            @if ($possibleCount > 0)
                <span class="inline-flex items-center gap-1.5"><span class="size-3.5 rounded-full border-2 border-brand"></span>Möglich</span>
            @endif
            <span class="inline-flex items-center gap-1.5"><span class="size-3.5 rounded-full" style="background: var(--wb-today-bg); border: 2px solid var(--wb-today-line)"></span>Heute</span>
            <span class="inline-flex items-center gap-1.5"><span class="size-3.5 rounded-full bg-soft"></span>Abwesend</span>
            <span class="inline-flex items-center gap-1.5"><span class="size-3.5 rounded-full border-2 border-dashed border-fg"></span>Lehrgang</span>
            @if ($sideCount > 0)
                <span class="inline-flex items-center gap-1.5"><span class="size-3.5 rounded-full border-2 border-dotted border-muted"></span>Nebendienst</span>
            @endif
            @if ($missions->isNotEmpty())
                <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-full border-2 border-card bg-accent ring-1 ring-line"></span>Einsatz</span>
            @endif
            <span class="inline-flex items-center gap-1.5"><span class="h-[3px] w-3.5 rounded-full bg-danger"></span>Feiertag</span>
            @if ($wishes->isNotEmpty())
                <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-warn"></span>Freiwunsch</span>
            @endif
        </div>
    </section>

    @if ($provisional)
        <p class="mx-1 text-sm text-muted">Vorläufig: Die möglichen Dienste dieses Monats sind nur aus dem Muster gerechnet und noch nicht mit dem Jahresplan abgeglichen. <a class="font-semibold underline" href="{{ route('rotation.index') }}">Stand ändern</a></p>
    @endif

    @if (! $first->isSameMonth($today))
        <button type="button" wire:click="goToToday" class="btn-quiet self-start">Zu heute</button>
    @endif

    @if ($selectedDay)
        <section class="appear card flex flex-col gap-3" wire:key="sheet-{{ $selected }}">
            <div class="flex items-center gap-2">
                <h2 class="mr-auto text-lg">{{ $selectedDay->date->isoFormat('dddd, D. MMMM') }}</h2>
                <button type="button" wire:click="selectDay('{{ $selected }}')" class="icon-btn size-9!" aria-label="Tag schließen">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M6 6 L18 18 M18 6 L6 18"/></svg>
                </button>
            </div>

            @if ($holiday = $holidays[$selected] ?? null)
                <p class="flex flex-wrap items-center gap-2 text-[15px]">
                    <span class="chip bg-soft">{{ $holiday->name }}</span>
                    <a class="text-muted underline" href="{{ route('rules.show') }}#feiertage">{{ $holiday->credited ? ShiftType::formatDuration($holidayMinutes).' Gutschrift auf dem Jahreskonto' : 'ohne Gutschrift an diesem Wochentag' }}</a>
                </p>
            @endif

            @if ($wish = $wishes[$selected] ?? null)
                <p class="flex flex-wrap items-center gap-2 text-[15px]">
                    <span class="chip bg-soft">{{ $wish->label() }}</span>
                    <span class="text-muted">{{ mb_strtolower($wish->statusLabel()) }}</span>
                    <a class="ml-auto font-semibold underline" href="{{ route('wishes.index', ['monat' => $wish->date->format('Y-m')]) }}#tag-{{ $selected }}">Ändern</a>
                </p>
            @endif

            @if ($count = $missions[$selected] ?? null)
                <p class="flex flex-wrap items-center gap-2 text-[15px]">
                    <span class="chip bg-soft">{{ $count === 1 ? '1 Einsatz' : "{$count} Einsätze" }}</span>
                    <span class="text-muted">in diesem Dienst</span>
                    <a class="ml-auto font-semibold underline" href="{{ route('review.index', ['jahr' => $selectedDay->date->year]) }}#monat-{{ $selectedDay->date->month }}">Im Rückblick</a>
                </p>
            @endif

            @if ($selectedDay->absence)
                <p class="flex items-center gap-2 text-[15px]">
                    <span class="chip bg-soft">{{ $selectedDay->absence->label() }}</span>
                    <span class="text-muted">{{ $selectedDay->absence->starts_on->isoFormat('D.M.') }} – {{ $selectedDay->absence->ends_on->isoFormat('D.M.') }}</span>
                    <a class="ml-auto font-semibold underline" href="{{ route('absences.index', ['bearbeiten' => $selectedDay->absence->id]) }}">Ändern</a>
                </p>
            @endif

            @forelse ($selectedDay->shifts as $shift)
                @continue($editing === $shift->key() || $detailing === $shift->key())
                <div class="flex flex-col gap-2.5 rounded-2xl border border-line p-3.5" wire:key="shift-{{ $shift->key() }}">
                    <div class="flex flex-col gap-0.5">
                        <span class="text-[15px] font-bold {{ $shift->isActive() || $shift->isPossible() ? '' : 'text-muted line-through' }}">{{ $shift->type->name }}</span>
                        <span class="text-sm text-muted">
                            {{ $shift->timeLabel() }} · {{ ShiftType::formatDuration($shift->minutes()) }}@if ($shift->credited() !== $shift->minutes()), {{ ShiftType::formatDuration($shift->credited()) }} angerechnet @endif

                            @if ($shift->isPossible()) · möglicher Dienst nach Rhythmus
                            @elseif ($shift->isCancelled()) · entfällt
                            @elseif ($shift->coveredByAbsence) · entfällt wegen {{ $selectedDay->absence->label() }}
                            @elseif ($shift->fromRule() && ! $shift->record) · nach Regel
                            @endif
                        </span>
                        @if ($shift->note())
                            <span class="text-sm">{{ $shift->note() }}</span>
                        @endif
                    </div>
                    @if ($shift->record?->hasDetails())
                        <dl class="flex flex-col gap-1 border-t border-line pt-2.5 text-sm">
                            @if ($shift->record->assignmentLabel() !== '')
                                <div><dt class="sr-only">Einteilung</dt><dd class="font-semibold">{{ $shift->record->assignmentLabel() }}</dd></div>
                            @endif
                            @if ($shift->record->exerciseList() !== [])
                                <div><dt class="inline text-muted">Übungen:</dt> <dd class="inline">{{ collect($shift->record->exerciseList())->map(fn ($exercise) => $exercise['name'].($exercise['pa'] ? ' (unter PA)' : ''))->implode(', ') }}</dd></div>
                            @endif
                            @if ($shift->record->remarks)
                                <div><dt class="inline text-muted">Besonderheiten:</dt> <dd class="inline">{{ $shift->record->remarks }}</dd></div>
                            @endif
                        </dl>
                    @endif
                    <div class="flex flex-wrap gap-2">
                        @if ($shift->isPossible())
                            <button type="button" class="btn h-11! text-sm!" wire:click="confirmShift('{{ $shift->key() }}')">Dienst bestätigen</button>
                            <button type="button" class="btn-quiet" wire:click="startEdit('{{ $shift->key() }}')">Mit Änderung</button>
                        @elseif (! $shift->isCancelled())
                            @if ($shift->isActive())
                                <button type="button" class="{{ $shift->record?->hasDetails() ? 'btn-quiet' : 'btn h-11! text-sm!' }}" wire:click="startDetails('{{ $shift->key() }}')">{{ $shift->record?->hasDetails() ? 'Einteilung ändern' : 'Einteilung eintragen' }}</button>
                            @endif
                            <button type="button" class="btn-quiet" wire:click="startEdit('{{ $shift->key() }}')">{{ $shift->isActive() ? 'Zeiten ändern' : 'Ändern' }}</button>
                            <button type="button" class="btn-danger" wire:click="cancelShift('{{ $shift->key() }}')"
                                    @if (! $shift->fromRule()) wire:confirm="Diesen Dienst löschen?" @endif>
                                {{ $shift->fromRule() ? 'Fällt aus' : 'Löschen' }}
                            </button>
                        @endif
                        @if ($shift->fromRule() && $shift->record && $shift->isCancelled())
                            <button type="button" class="btn-quiet" wire:click="restoreRule('{{ $shift->key() }}')">Zurück zur Regel</button>
                        @endif
                    </div>
                </div>
            @empty
                @if (! $selectedDay->absence && $editing === null)
                    <p class="text-[15px] text-muted">Kein Dienst an diesem Tag.</p>
                @endif
            @endforelse

            @if ($detailing !== null)
                <form wire:submit="saveDetails" class="flex flex-col gap-3.5 rounded-2xl border border-line p-3.5" wire:key="details-{{ $detailing }}">
                    <div class="flex flex-col gap-0.5">
                        <h3 class="text-[15px] font-bold">Einteilung im Dienst</h3>
                        @if ($prefilled)
                            <p class="text-sm text-muted">Vorbelegt wie im letzten Dienst. Ändere nur, was anders war.</p>
                        @endif
                    </div>
                    @foreach ([['station', 'Wache', $station], ['vehicle', 'Fahrzeug', $vehicle], ['role', 'Funktion', $role]] as [$field, $fieldLabel, $current])
                        @php $options = $lists[$field] ?? []; @endphp
                        <div>
                            <label class="label" for="detail-{{ $field }}">{{ $fieldLabel }}</label>
                            <select class="field" id="detail-{{ $field }}" wire:model="{{ $field }}">
                                <option value="">Keine Angabe</option>
                                @if ($current !== '' && ! in_array($current, $options, true))
                                    <option value="{{ $current }}">{{ $current }}</option>
                                @endif
                                @foreach ($options as $option)
                                    <option value="{{ $option }}">{{ $option }}</option>
                                @endforeach
                            </select>
                            @error($field) <p class="error">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                    @php $exerciseOptions = array_values(array_unique([...($lists['exercise'] ?? []), ...$exercises, ...$underPa])); @endphp
                    @if ($exerciseOptions !== [])
                        <fieldset class="flex flex-col">
                            <legend class="label">Übungen</legend>
                            @foreach ($exerciseOptions as $index => $option)
                                <div class="flex items-center gap-3 border-b border-line py-1 last:border-b-0">
                                    <label class="flex min-h-11 min-w-0 flex-1 items-center gap-3 text-[15px]">
                                        <input type="checkbox" class="size-5 flex-none" wire:model="exercises" value="{{ $option }}">
                                        <span class="min-w-0">{{ $option }}</span>
                                    </label>
                                    <label class="flex min-h-11 flex-none items-center gap-2 text-sm text-muted">
                                        <input type="checkbox" class="size-5" wire:model="underPa" value="{{ $option }}" aria-label="{{ $option }} unter PA">
                                        unter PA
                                    </label>
                                </div>
                            @endforeach
                        </fieldset>
                    @endif
                    <div>
                        <label class="label" for="detail-remarks">Besonderheiten <span class="font-normal text-muted">(freiwillig)</span></label>
                        <textarea class="field" id="detail-remarks" rows="2" maxlength="500" wire:model="remarks"></textarea>
                        @error('remarks') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex gap-2">
                        <button type="submit" class="btn flex-1">Speichern</button>
                        <button type="button" class="btn-quiet h-12!" wire:click="cancelForm">Abbrechen</button>
                    </div>
                    <p class="text-sm text-muted">Einsätze dieses Dienstes übernehmen Fahrzeug und Funktion. <a class="font-semibold underline" href="{{ route('duty-options.index') }}">Listen pflegen</a></p>
                </form>
            @elseif ($editing !== null)
                <form wire:submit="save" class="flex flex-col gap-3.5 rounded-2xl border border-line p-3.5">
                    <h3 class="text-[15px] font-bold">{{ $editing === 'new' ? 'Dienst eintragen' : 'Dienst ändern' }}</h3>
                    <div>
                        <label class="label" for="shift-type">Dienstart</label>
                        <select class="field" id="shift-type" wire:model.live="typeId">
                            @foreach ($types as $type)
                                <option value="{{ $type->id }}">{{ $type->name }}</option>
                            @endforeach
                        </select>
                        @error('typeId') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="label" for="shift-start">Beginn</label>
                            <input class="field" id="shift-start" type="time" wire:model="start" required>
                            @error('start') <p class="error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="label" for="shift-hours">Dauer in Stunden</label>
                            <input class="field" id="shift-hours" type="text" inputmode="decimal" wire:model="hours" required>
                            @error('hours') <p class="error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div>
                        <label class="label" for="shift-credited">Davon angerechnet, in Stunden</label>
                        <input class="field" id="shift-credited" type="text" inputmode="decimal" wire:model="credited" required>
                        @error('credited') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="label" for="shift-note">Notiz <span class="font-normal text-muted">(freiwillig)</span></label>
                        <input class="field" id="shift-note" type="text" maxlength="500" wire:model="note">
                        @error('note') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex gap-2">
                        <button type="submit" class="btn flex-1">Speichern</button>
                        <button type="button" class="btn-quiet h-12!" wire:click="cancelForm">Abbrechen</button>
                    </div>
                </form>
            @else
                <button type="button" class="{{ collect($selectedDay->shifts)->contains(fn ($s) => $s->isPossible()) ? 'btn-quiet' : 'btn' }}" wire:click="startAdd">Anderen Dienst eintragen</button>
                <p class="flex flex-wrap items-center gap-x-2 gap-y-1 border-t border-line pt-3 text-sm text-muted">
                    <span>Jahresplan: {{ $planDuty ? 'Diensttag' : 'kein Diensttag' }}{{ $planException ? ', abweichend vom Muster' : '' }}</span>
                    <button type="button" class="ml-auto cursor-pointer font-semibold text-fg underline" wire:click="setPlanDay({{ $planDuty ? 'false' : 'true' }})">
                        {{ $planDuty ? 'Aus Jahresplan nehmen' : 'In Jahresplan aufnehmen' }}
                    </button>
                </p>
            @endif
        </section>
    @endif

    <h2 class="mx-1 mt-1">Kommende Dienste</h2>
    <section class="list px-4!">
        @forelse ($upcoming as $shift)
            <button type="button" class="row cursor-pointer text-left" wire:key="up-{{ $shift->key() }}-{{ $shift->date->format('Ymd') }}"
                    wire:click="showDay('{{ $shift->date->format('Y-m-d') }}')">
                <span class="flex size-11 flex-none flex-col items-center justify-center rounded-[14px] bg-brand text-on-brand">
                    <span class="text-[11px] leading-tight font-semibold">{{ $shift->date->isoFormat('dd') }}</span>
                    <span class="text-base leading-tight font-extrabold">{{ $shift->date->day }}</span>
                </span>
                <span class="flex min-w-0 flex-col gap-px">
                    <span class="truncate text-[15px] font-bold">{{ $shift->type->name }}</span>
                    <span class="truncate text-sm text-muted">{{ $shift->date->isoFormat('D. MMMM') }} · {{ $shift->timeLabel() }}{{ $shift->note() ? ' · '.$shift->note() : '' }}</span>
                </span>
                <span class="ml-auto flex">@include('partials.chevron')</span>
            </button>
        @empty
            <p class="py-4 text-[15px] text-muted">Noch kein Dienst eingetragen. Tippe im Kalender auf einen Tag, um einen Dienst zu bestätigen.</p>
        @endforelse
    </section>
</div>
