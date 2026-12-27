@extends('layouts.app')

@section('title', 'Import')

@section('content')
    @include('partials.page-header', ['title' => 'Import', 'back' => route('settings.index'), 'lead' => 'Dienste und Abwesenheiten aus Supershift oder einer Kalenderdatei übernehmen.'])

    <main class="flex flex-col gap-4">
        @if ($waiting)
            <livewire:import-preview />

            <form method="POST" action="{{ route('import.destroy') }}">
                @csrf @method('DELETE')
                <button class="btn-quiet h-12! w-full" type="submit">Datei verwerfen</button>
            </form>
        @else
            <form method="POST" action="{{ route('import.store') }}" enctype="multipart/form-data" class="card flex flex-col gap-3.5" data-busy="Wird gelesen …">
                @csrf
                <h2 class="text-lg">Datei wählen</h2>
                <div>
                    <label class="label" for="calendar">Jahresübersicht aus Supershift (.pdf) oder Kalenderdatei (.ics) <span class="font-normal text-muted">(höchstens {{ $maxMegabytes }} MB)</span></label>
                    <input class="field" id="calendar" name="calendar" type="file" required accept=".pdf,.ics,application/pdf,text/calendar">
                    @error('calendar') <p class="error">{{ $message }}</p> @enderror
                </div>
                <button class="btn" type="submit">Hochladen und ansehen</button>
                <div class="busy-note" role="status" aria-live="polite" hidden>
                    <div class="busy-bar" aria-hidden="true"><span></span></div>
                    <p class="text-[15px] font-semibold">Die Datei wird hochgeladen und gelesen.</p>
                    <p class="text-sm text-muted">Das dauert einen Moment. Bitte die Seite offen lassen, bis die Vorschau erscheint.</p>
                </div>
                <p class="text-sm text-muted">Es wird noch nichts gespeichert. Du siehst erst eine Vorschau und entscheidest, was übernommen wird.</p>
            </form>

            <section class="card flex flex-col gap-3">
                <h2 class="text-lg">So kommst du an die Datei</h2>
                <div>
                    <h3>Aus Supershift als PDF</h3>
                    <p class="text-[15px] text-muted">In Supershift die Jahresübersicht als PDF exportieren und hier hochladen. Die PDF kennt je Tag nur das farbige Symbol, keine Namen und keine Uhrzeiten. In der Vorschau wählst du deshalb einmal je Farbe, welcher Dienst das ist. Übernommen wird mit den üblichen Zeiten der Dienstart.</p>
                    <p class="mt-1.5 text-[15px] text-muted">Was in der Jahresübersicht kein Symbol hat, etwa Urlaub, trägst du danach von Hand ein.</p>
                </div>
                <div>
                    <h3>Aus einem Kalender als .ics</h3>
                    <p class="text-[15px] text-muted">Schreibt Supershift deine Dienste in einen Kalender, geht auch dessen Datei, mit Namen und Uhrzeiten. Am Mac in der App Kalender den Kalender anklicken, dann oben Ablage, Exportieren, Exportieren.</p>
                </div>
                <p class="text-sm text-muted">Private Termine in der Datei sind kein Problem: Übernommen wird nur, was du in der Vorschau zuordnest.</p>
            </section>
        @endif
    </main>
@endsection
