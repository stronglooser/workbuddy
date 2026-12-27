@extends('layouts.app')

@section('title', 'Zeitnachweis '.$timesheet->title())

@php
    use App\Timesheet\Finding;

    $h = fn (float $hours) => number_format($hours, 2, ',', '.')."\u{a0}h";
    $dots = [Finding::OK => 'bg-ok', Finding::DEVIATION => 'bg-danger', Finding::NOTE => 'bg-warn', 'vorlaeufig' => 'border-2 border-fg', 'ok' => 'bg-ok'];
    $count = $check->deviationCount();
    $stated = $check->statementMinutes() / 60;
    $booked = $check->appMinutes() / 60;
    $flagged = array_filter($check->days, fn ($day) => $day->status() !== 'ok');
    $new = array_filter($proposals, fn ($proposal) => ! $proposal->changes);
    $changes = array_filter($proposals, fn ($proposal) => $proposal->changes);
    $labels = config('workbuddy.timesheet.accounts');
    $open = $statement->balance($labels['year']);
@endphp

@section('content')
    @include('partials.page-header', ['title' => $timesheet->title(), 'back' => route('timesheets.index'), 'lead' => 'Zeitnachweis vom '.$statement->from->isoFormat('D.M.').' bis '.$statement->to->isoFormat('D.M.YYYY')])

    <main class="rise flex flex-col gap-4">
        <section class="flex flex-col gap-3.5 overflow-hidden rounded-3xl bg-brand p-5 text-on-brand">
            <div class="flex flex-col gap-1">
                <span class="text-sm font-semibold">Ergebnis der Prüfung</span>
                <span class="text-[34px] leading-none font-extrabold tracking-tight">{{ $count === 0 ? 'Passt' : ($count === 1 ? '1 Abweichung' : "{$count} Abweichungen") }}</span>
                <span class="font-medium">
                    @if (abs($stated - $booked) < 0.01)
                        Nachweis und App rechnen beide {{ $h($stated) }} an.
                    @else
                        Der Nachweis rechnet {{ $h($stated) }} an, die App {{ $h($booked) }}.
                    @endif
                </span>
            </div>
            <dl class="grid grid-cols-3 gap-2 text-sm">
                <div class="flex flex-col"><dt class="opacity-80">Jahreskonto</dt><dd class="text-base font-bold tabular-nums">{{ $open === null ? 'fehlt' : ($open >= 0 ? $h($open).' offen' : $h(-$open).' plus') }}</dd></div>
                <div class="flex flex-col"><dt class="opacity-80">Gleitzeit</dt><dd class="text-base font-bold tabular-nums">{{ $statement->balance($labels['flex']) === null ? 'fehlt' : $h($statement->balance($labels['flex'])) }}</dd></div>
                <div class="flex flex-col"><dt class="opacity-80">Resturlaub</dt><dd class="text-base font-bold tabular-nums">{{ $statement->balance($labels['vacation']) === null ? 'fehlt' : number_format($statement->balance($labels['vacation']), 0, ',', '.') }}</dd></div>
            </dl>
            <div class="stripe -mx-5 mt-0.5 -mb-5" aria-hidden="true"></div>
        </section>

        @if (! $statement->isComplete())
            <section class="card flex flex-col gap-2 border-danger!">
                <h2 class="text-lg text-danger">Nicht vollständig gelesen</h2>
                <p class="text-[15px]">Aus dieser PDF konnte ich nicht alle Tage lesen: {{ count($statement->missingDays()) }} von {{ count($statement->missingDays()) + count($statement->days) }} fehlen. Deshalb wird aus diesem Nachweis vorerst nichts übernommen. Die PDF ist gespeichert und wird von selbst neu eingelesen, sobald der Fehler behoben ist.</p>
            </section>
        @endif

        @if (! $statement->coversMonth() || $statement->provisionalFrom)
            <p class="mx-1 text-sm text-muted">
                @if (! $statement->coversMonth()) Der Nachweis reicht erst bis zum {{ $statement->to->isoFormat('D. MMMM') }}. @endif
                @if ($statement->provisionalFrom) Ab dem {{ $statement->provisionalFrom->isoFormat('D. MMMM') }} sind die Ergebnisse vorläufig. Diese Tage zählen nicht als Abweichung und werden noch nicht übernommen. @endif
                Lade den Monat später noch einmal hoch, der neue Nachweis ersetzt diesen.
            </p>
        @endif

        <h2 class="mx-1 mt-1">Rechnet der Nachweis richtig?</h2>
        <section class="list">
            @foreach ($check->findings as $finding)
                <div class="row items-start!">
                    <span class="mt-1.5 size-2.5 flex-none rounded-full {{ $dots[$finding->level] }}" aria-hidden="true"></span>
                    <span class="flex min-w-0 flex-col gap-px">
                        <span class="text-[15px] font-semibold">{{ $finding->title }}</span>
                        <span class="text-sm text-muted">{{ $finding->text }}</span>
                    </span>
                </div>
            @endforeach
        </section>

        <h2 class="mx-1 mt-1">Tage, die nicht zusammenpassen</h2>
        @if ($flagged === [])
            <p class="mx-1 text-[15px] text-muted">Alle {{ count($check->days) }} Tage des Nachweises passen zu deinen Einträgen.</p>
        @else
            <section class="list">
                @foreach ($flagged as $day)
                    <div class="row items-start!">
                        <span class="mt-1.5 size-2.5 flex-none rounded-full {{ $dots[$day->status()] }}" aria-hidden="true"></span>
                        <span class="flex min-w-0 flex-col gap-1">
                            <span class="text-[15px] font-semibold">
                                <a class="underline" href="{{ route('shifts.index', ['monat' => $day->date->format('Y-m')]) }}">{{ $day->date->isoFormat('dd, D. MMMM') }}</a>@if ($day->provisional) <span class="font-normal text-muted">· vorläufig</span>@endif
                            </span>
                            <span class="text-sm text-muted">Nachweis: {{ $day->day->label() }}{{ $day->day->from && $day->day->from !== '00:00' ? ", {$day->day->from} bis {$day->day->to} Uhr" : '' }} · App: {{ $day->appLabel }}</span>
                            @foreach ($day->issues as $issue)
                                <span class="text-sm">{{ $issue->text }}</span>
                            @endforeach
                        </span>
                    </div>
                @endforeach
            </section>
        @endif

        @if ($proposals !== [])
            <h2 class="mx-1 mt-1">Aus dem Nachweis übernehmen</h2>
            <form method="POST" action="{{ route('timesheets.adopt', $timesheet->id) }}" class="flex flex-col gap-4">
                @csrf
                @foreach ([['Fehlt in der App', $new, true], ['Schon eingetragen, aber anders', $changes, false]] as [$heading, $group, $checked])
                    @continue($group === [])
                    <section class="card flex flex-col gap-3">
                        <h3>{{ $heading }}</h3>
                        @if (! $checked)
                            <p class="text-sm text-muted">Diese Einträge gibt es schon. Sie werden nur geändert, wenn du sie ankreuzt.</p>
                        @endif
                        @foreach ($group as $proposal)
                            <label class="flex items-start gap-3">
                                <input class="mt-1 size-5 flex-none accent-[var(--wb-fg)]" type="checkbox" name="keys[]" value="{{ $proposal->key }}" @checked($checked && ! $proposal->choice)>
                                <span class="flex min-w-0 flex-col gap-px">
                                    <span class="text-[15px] font-semibold">{{ $proposal->date->isoFormat('dd, D.M.') }} · {{ $proposal->title }}</span>
                                    <span class="text-sm text-muted">{{ $proposal->detail }}</span>
                                </span>
                            </label>
                            @if ($proposal->choice)
                                <div class="ml-8">
                                    <label class="label" for="type-{{ $proposal->key }}">Diese Bezeichnung kenne ich nicht. Als welche Dienstart?</label>
                                    <select class="field" id="type-{{ $proposal->key }}" name="types[{{ $proposal->key }}]">
                                        @foreach ($shiftTypes as $type)
                                            <option value="{{ $type->id }}" @selected($type->id === $proposal->data['shift_type_id'])>{{ $type->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                        @endforeach
                    </section>
                @endforeach
                <button class="btn" type="submit">Auswahl übernehmen</button>
                <p class="mx-1 text-sm text-muted">Dienste kommen mit den Stempelzeiten und den angerechneten Stunden aus dem Nachweis. Einsätze stehen als Notiz am Dienst und im <a class="font-semibold underline" href="{{ route('review.index', ['jahr' => $statement->from->year]) }}">Rückblick</a>.</p>
            </form>
        @endif

        <details class="card">
            <summary class="cursor-pointer text-[15px] font-semibold">Alle Tage des Nachweises</summary>
            <div class="mt-3 flex flex-col gap-2.5">
                @foreach ($check->days as $day)
                    <div class="flex items-baseline gap-3 text-sm">
                        <span class="w-14 flex-none font-semibold tabular-nums">{{ $day->date->isoFormat('dd D.') }}</span>
                        <span class="min-w-0 flex-1">
                            {{ $day->day->label() }}@if ($day->day->from && $day->day->from !== '00:00') <span class="text-muted">{{ $day->day->from }} bis {{ $day->day->to }}</span>@endif
                            @if ($day->day->missions !== []) <span class="text-muted">· {{ count($day->day->missions) }} {{ count($day->day->missions) === 1 ? 'Einsatz' : 'Einsätze' }}</span>@endif
                        </span>
                        <span class="flex-none tabular-nums {{ $day->day->creditedMinutes() > 0 ? '' : 'text-muted' }}">{{ $day->day->creditedMinutes() > 0 ? $h($day->day->creditedMinutes() / 60) : 'ohne' }}</span>
                    </div>
                @endforeach
            </div>
        </details>

        <section class="flex flex-col gap-3">
            @if ($hasFile)
                <a class="btn-quiet flex h-12! w-full items-center justify-center" href="{{ route('timesheets.file', $timesheet->id) }}" target="_blank" rel="noopener">PDF öffnen</a>
            @endif
            <form method="POST" action="{{ route('timesheets.destroy', $timesheet->id) }}" onsubmit="return confirm('Nachweis und PDF löschen? Übernommene Einträge bleiben.')">
                @csrf @method('DELETE')
                <button class="btn-danger h-12! w-full" type="submit">Nachweis löschen</button>
            </form>
        </section>
    </main>
@endsection
