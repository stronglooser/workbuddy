@extends('layouts.app')

@section('title', 'Import')

@section('content')
    @include('partials.page-header', ['title' => 'Import', 'back' => route('settings.index'), 'lead' => 'Dienste und Abwesenheiten aus einer Kalenderdatei übernehmen, zum Beispiel aus Supershift.'])

    <main class="flex flex-col gap-4">
        @if ($waiting)
            <livewire:import-preview />

            <form method="POST" action="{{ route('import.destroy') }}">
                @csrf @method('DELETE')
                <button class="btn-quiet h-12! w-full" type="submit">Datei verwerfen</button>
            </form>
        @else
            <form method="POST" action="{{ route('import.store') }}" enctype="multipart/form-data" class="card flex flex-col gap-3.5">
                @csrf
                <h2 class="text-lg">Kalenderdatei wählen</h2>
                <div>
                    <label class="label" for="calendar">Datei mit der Endung .ics <span class="font-normal text-muted">(höchstens {{ $maxMegabytes }} MB)</span></label>
                    <input class="field" id="calendar" name="calendar" type="file" required accept=".ics,text/calendar">
                    @error('calendar') <p class="error">{{ $message }}</p> @enderror
                </div>
                <button class="btn" type="submit">Hochladen und ansehen</button>
                <p class="text-sm text-muted">Es wird noch nichts gespeichert. Du siehst erst eine Vorschau und entscheidest, was übernommen wird.</p>
            </form>

            <section class="card flex flex-col gap-3">
                <h2 class="text-lg">So kommst du an die Datei</h2>
                <p class="text-[15px] text-muted">Supershift selbst gibt keine Datei aus, schreibt die Dienste aber in einen Kalender („Kalender-Export“ in Supershift). Diesen Kalender holst du als Datei:</p>
                <div>
                    <h3>Am Mac</h3>
                    <p class="text-[15px] text-muted">In der App Kalender links den Kalender mit den Diensten anklicken, dann oben Ablage, Exportieren, Exportieren. Die gespeicherte Datei hier hochladen.</p>
                </div>
                <div>
                    <h3>Am iPhone</h3>
                    <p class="text-[15px] text-muted">In der App Kalender unten auf Kalender, beim Kalender mit den Diensten auf das i, „Öffentlicher Kalender“ einschalten und den Link kopieren. Den Link in Safari einfügen, vorne „webcal“ durch „https“ ersetzen und öffnen. Die geladene Datei hier hochladen und den öffentlichen Kalender danach wieder ausschalten.</p>
                </div>
                <p class="text-sm text-muted">Stehen in dem Kalender auch private Termine, ist das kein Problem: Übernommen wird nur, was du in der Vorschau zuordnest.</p>
            </section>
        @endif
    </main>
@endsection
