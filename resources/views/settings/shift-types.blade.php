@extends('layouts.app')

@section('title', 'Dienstarten')

@section('content')
    @include('partials.page-header', ['title' => 'Dienstarten', 'back' => route('settings.index'), 'lead' => 'Name, Beginn und Dauer deiner Dienste.'])

    <main class="flex flex-col gap-4">
        <section class="list">
            @foreach ($active as $type)
                <div class="row">
                    <span class="flex size-11 flex-none items-center justify-center rounded-[14px] bg-brand text-sm font-extrabold text-on-brand">{{ $type->short }}</span>
                    <span class="flex min-w-0 flex-col gap-px">
                        <span class="truncate text-[15px] font-bold">{{ $type->name }}</span>
                        <span class="text-sm text-muted">ab {{ $type->starts_at }} · {{ $type->durationLabel() }}, davon {{ \App\Models\ShiftType::formatDuration($type->credited_minutes) }}@if ($type->account === 'freiwillig') · Freiwilligenkonto @endif @if (! $type->commute) · ohne Fahrt @endif @if ($type->side) · Nebendienst @endif</span>
                    </span>
                    <a class="btn-quiet ml-auto" href="{{ route('shift-types.index', ['bearbeiten' => $type->id]) }}#formular">Ändern</a>
                </div>
            @endforeach
        </section>

        <form method="POST" class="card flex flex-col gap-3.5" id="formular"
              action="{{ $editing ? route('shift-types.update', $editing->id) : route('shift-types.store') }}">
            @csrf
            @if ($editing) @method('PUT') @endif
            <h2 class="text-lg">{{ $editing ? 'Dienstart ändern' : 'Neue Dienstart' }}</h2>
            <div class="grid grid-cols-[1fr_5.5rem] gap-3">
                <div>
                    <label class="label" for="name">Name</label>
                    <input class="field" id="name" name="name" type="text" maxlength="60" required value="{{ old('name', $editing?->name) }}">
                </div>
                <div>
                    <label class="label" for="short">Kürzel</label>
                    <input class="field" id="short" name="short" type="text" maxlength="4" required value="{{ old('short', $editing?->short) }}">
                </div>
            </div>
            @error('name') <p class="error">{{ $message }}</p> @enderror
            @error('short') <p class="error">{{ $message }}</p> @enderror
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="label" for="starts_at">Beginn</label>
                    <input class="field" id="starts_at" name="starts_at" type="time" required value="{{ old('starts_at', $editing?->starts_at ?? '07:00') }}">
                    @error('starts_at') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="duration_hours">Dauer in Stunden</label>
                    <input class="field" id="duration_hours" name="duration_hours" type="number" min="0.25" max="72" step="0.25" required
                           value="{{ old('duration_hours', $editing ? $editing->duration_minutes / 60 : 24) }}">
                    @error('duration_hours') <p class="error">{{ $message }}</p> @enderror
                </div>
            </div>
            <div>
                <label class="label" for="credited_hours">Davon angerechnet, in Stunden</label>
                <input class="field" id="credited_hours" name="credited_hours" type="number" min="0" max="72" step="0.25" required
                       value="{{ old('credited_hours', $editing ? $editing->credited_minutes / 60 : 16) }}">
                <p class="mt-1.5 text-sm text-muted">Zum Beispiel 24 Stunden Anwesenheit, von denen 16 als Arbeitszeit zählen.</p>
                @error('credited_hours') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="account">Gebucht auf</label>
                <select class="field" id="account" name="account">
                    @foreach (\App\Models\ShiftType::ACCOUNTS as $key => $label)
                        <option value="{{ $key }}" @selected(old('account', $editing?->account ?? 'jahr') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <p class="mt-1.5 text-sm text-muted">Freiwilligendienste laufen auf ein eigenes Konto und zählen nicht zum Jahressoll. <a class="underline" href="{{ route('rules.show') }}#dienstarten">Mehr dazu</a></p>
                @error('account') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="flex items-center gap-3 text-[15px] font-semibold">
                    <input type="checkbox" name="commute" value="1" class="size-5" @checked(old('commute', $editing?->commute ?? true))>
                    Mit Fahrt zur Arbeit
                </label>
                <p class="mt-1.5 text-sm text-muted">Dienste dieser Art zählen bei den <a class="underline" href="{{ route('commute.index') }}">Arbeitsfahrten</a> für die Steuererklärung. Aus bei Bereitschaft von zu Hause.</p>
            </div>
            <div>
                <label class="flex items-center gap-3 text-[15px] font-semibold">
                    <input type="checkbox" name="side" value="1" class="size-5" @checked(old('side', $editing?->side ?? false))>
                    Nebendienst
                </label>
                <p class="mt-1.5 text-sm text-muted">Für Tätigkeiten außerhalb des Feuerwehrdienstes, etwa Winterdienst. Sie stehen im Kalender abgesetzt und zählen nicht als Dienst.</p>
            </div>
            <div class="flex gap-2">
                <button class="btn flex-1" type="submit">Speichern</button>
                @if ($editing)
                    <a class="btn-quiet h-12!" href="{{ route('shift-types.index') }}">Abbrechen</a>
                @endif
            </div>
        </form>

        @if ($editing)
            <form method="POST" action="{{ route('shift-types.archive', $editing->id) }}">
                @csrf
                <button class="btn-danger" type="submit">{{ $editing->archived_at ? 'Wieder aktivieren' : 'Archivieren' }}</button>
                <p class="mt-2 text-sm text-muted">Archivierte Dienstarten stehen nicht mehr zur Auswahl. Vorhandene Dienste bleiben erhalten.</p>
            </form>
        @endif

        @if ($archived->isNotEmpty())
            <h2 class="mx-1 mt-1">Archiviert</h2>
            <section class="list">
                @foreach ($archived as $type)
                    <div class="row">
                        <span class="text-[15px] font-semibold text-muted">{{ $type->name }}</span>
                        <a class="btn-quiet ml-auto" href="{{ route('shift-types.index', ['bearbeiten' => $type->id]) }}#formular">Ändern</a>
                    </div>
                @endforeach
            </section>
        @endif
    </main>
@endsection
