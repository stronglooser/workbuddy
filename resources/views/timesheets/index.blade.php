@extends('layouts.app')

@section('title', 'Zeitnachweise')

@php
    $h = fn (float $hours) => number_format($hours, 2, ',', '.')."\u{a0}h";
@endphp

@section('content')
    @include('partials.page-header', ['title' => 'Zeitnachweise', 'back' => route('account.index'), 'lead' => 'Monatsnachweise prüfen, mit deinen Einträgen vergleichen und als Quelle übernehmen.'])

    <main class="rise flex flex-col gap-4">
        <form method="POST" action="{{ route('timesheets.store') }}" enctype="multipart/form-data" class="card flex flex-col gap-3.5" data-busy="Wird geprüft …">
            @csrf
            <h2 class="text-lg">Nachweis hochladen</h2>
            <div>
                <label class="label" for="files">Zeitnachweis als PDF, auch mehrere Monate auf einmal <span class="font-normal text-muted">(je höchstens {{ $maxMegabytes }} MB)</span></label>
                <input class="field" id="files" name="files[]" type="file" required multiple accept=".pdf,application/pdf">
                @error('files') <p class="error">{{ $message }}</p> @enderror
                @error('files.*') <p class="error">{{ $message }}</p> @enderror
            </div>
            <button class="btn" type="submit">Hochladen und prüfen</button>
            <div class="busy-note" role="status" aria-live="polite" hidden>
                <div class="busy-bar" aria-hidden="true"><span></span></div>
                <p class="text-[15px] font-semibold">Die Nachweise werden hochgeladen und gelesen.</p>
                <p class="text-sm text-muted">Das dauert einen Moment. Bitte die Seite offen lassen, bis das Ergebnis erscheint.</p>
            </div>
            <p class="text-sm text-muted">Beim Hochladen wird an deinen Diensten nichts geändert. Die PDF bleibt gespeichert, damit du sie später wieder öffnen kannst. Sie ist nur nach Anmeldung in deinem Konto abrufbar. Ein neuer Nachweis für denselben Monat ersetzt den alten.</p>
        </form>

        @if ($rows->isNotEmpty())
            <h2 class="mx-1 mt-1">Deine Nachweise</h2>
            <section class="list">
                @foreach ($rows as $row)
                    @php
                        $count = $row['check']->deviationCount();
                        $statement = $row['statement'];
                        $parts = [$h($statement->total('credit')).' angerechnet'];
                        if (! $statement->coversMonth()) {
                            $parts[] = 'bis '.$statement->to->isoFormat('D.M.');
                        }
                        if (! $statement->isComplete()) {
                            $parts[] = 'nicht vollständig gelesen';
                        }
                        if ($row['open'] > 0) {
                            $parts[] = $row['open'].' zum Übernehmen';
                        }
                    @endphp
                    <a href="{{ route('timesheets.show', $row['timesheet']->id) }}" class="row">
                        <span class="flex min-w-0 flex-col gap-px">
                            <span class="truncate text-[15px] font-semibold">{{ $row['timesheet']->title() }}</span>
                            <span class="text-sm text-muted">{{ implode(', ', $parts) }}</span>
                        </span>
                        <span class="chip ml-auto gap-2 bg-soft whitespace-nowrap">
                            <span class="size-2.5 flex-none rounded-full {{ $count > 0 ? 'bg-danger' : 'bg-ok' }}" aria-hidden="true"></span>
                            {{ $count === 0 ? 'passt' : ($count === 1 ? '1 Abweichung' : "{$count} Abweichungen") }}
                        </span>
                        @include('partials.chevron')
                    </a>
                @endforeach
            </section>
        @else
            <section class="card flex flex-col gap-2 text-[15px]">
                <h2 class="text-lg">Das passiert mit dem Nachweis</h2>
                <p>Die Tabelle wird gelesen und nachgerechnet: Summen, Gleitzeit, Urlaubsschichten und die Kontostände von Monat zu Monat.</p>
                <p>Dann wird jeder Tag mit deinen Einträgen verglichen. Du siehst, wo Nachweis und App auseinanderliegen.</p>
                <p>Was in der App noch fehlt, kannst du aus dem Nachweis übernehmen: Dienste mit Stempelzeiten, Urlaub, Krankheit, BU-Tage und genehmigte Freiwünsche.</p>
            </section>
        @endif
    </main>
@endsection
