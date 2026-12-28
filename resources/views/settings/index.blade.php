@extends('layouts.app')

@section('title', 'Mehr')

@php
    $themeLabels = ['blau' => 'Blau', 'sand' => 'Sand', 'rot' => 'Rot'];
    $themeColors = ['blau' => '#1A1F2B', 'sand' => '#C5AE7C', 'rot' => '#C43E40'];
    $modeLabels = ['system' => 'Wie das Gerät', 'hell' => 'Hell', 'dunkel' => 'Dunkel'];
@endphp

@section('content')
    @include('partials.page-header', ['title' => 'Mehr', 'lead' => 'Regeln, Dienstplan, Design, Kalender-Abo und Zugang.'])

    <main class="flex flex-col gap-4">
        <section class="list">
            <a href="{{ route('rules.show') }}" class="row">
                <span class="text-[15px] font-semibold">Betriebsvereinbarung</span>
                <span class="ml-auto text-[15px] text-muted">einfach erklärt</span>
                @include('partials.chevron')
            </a>
            <a href="{{ route('vacation.index') }}" class="row">
                <span class="text-[15px] font-semibold">Urlaubsplaner</span>
                <span class="ml-auto text-[15px] text-muted">Urlaub und BU-Tage</span>
                @include('partials.chevron')
            </a>
            <a href="{{ route('wishes.index') }}" class="row">
                <span class="text-[15px] font-semibold">Freiwünsche</span>
                <span class="ml-auto text-[15px] text-muted">vorplanen, auswerten</span>
                @include('partials.chevron')
            </a>
            <a href="{{ route('timesheets.index') }}" class="row">
                <span class="text-[15px] font-semibold">Zeitnachweise</span>
                <span class="ml-auto text-[15px] text-muted">prüfen und übernehmen</span>
                @include('partials.chevron')
            </a>
            <a href="{{ route('review.index') }}" class="row">
                <span class="text-[15px] font-semibold">Rückblick</span>
                <span class="ml-auto text-[15px] text-muted">Dienste und Einsätze</span>
                @include('partials.chevron')
            </a>
            <a href="{{ route('commute.index') }}" class="row">
                <span class="text-[15px] font-semibold">Arbeitsfahrten</span>
                <span class="ml-auto text-[15px] text-muted">für die Steuererklärung</span>
                @include('partials.chevron')
            </a>
            <a href="{{ route('rules.edit') }}" class="row">
                <span class="text-[15px] font-semibold">Regelwerte</span>
                <span class="ml-auto text-[15px] text-muted">Soll, Urlaub, Feiertage</span>
                @include('partials.chevron')
            </a>
            <a href="{{ route('rotation.index') }}" class="row">
                <span class="text-[15px] font-semibold">Rotationsregel</span>
                <span class="ml-auto text-[15px] text-muted">Dienstrhythmus</span>
                @include('partials.chevron')
            </a>
            <a href="{{ route('shift-types.index') }}" class="row">
                <span class="text-[15px] font-semibold">Dienstarten</span>
                <span class="ml-auto text-[15px] text-muted">Zeiten und Namen</span>
                @include('partials.chevron')
            </a>
            <a href="{{ route('duty-options.index') }}" class="row">
                <span class="text-[15px] font-semibold">Listen</span>
                <span class="ml-auto text-[15px] text-muted">Wachen, Fahrzeuge, Funktionen</span>
                @include('partials.chevron')
            </a>
            <a href="{{ route('import.show') }}" class="row">
                <span class="text-[15px] font-semibold">Import</span>
                <span class="ml-auto text-[15px] text-muted">aus Supershift</span>
                @include('partials.chevron')
            </a>
        </section>

        <form method="POST" action="{{ route('settings.design') }}" class="card flex flex-col gap-4">
            @csrf @method('PUT')
            <h2 class="text-lg">Design</h2>
            <fieldset>
                <legend class="label">Uniform</legend>
                <div class="grid grid-cols-3 gap-2">
                    @foreach ($themeLabels as $key => $label)
                        <label class="flex cursor-pointer flex-col items-center gap-2 rounded-2xl border border-line p-3 text-sm font-semibold has-checked:border-2 has-checked:border-fg">
                            <input class="sr-only" type="radio" name="theme" value="{{ $key }}" @checked($user->theme === $key)>
                            <span class="size-10 rounded-full border border-line" style="background: {{ $themeColors[$key] }}"></span>
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <fieldset>
                <legend class="label">Helligkeit</legend>
                <div class="grid grid-cols-3 gap-2">
                    @foreach ($modeLabels as $key => $label)
                        <label class="flex h-12 cursor-pointer items-center justify-center rounded-2xl border border-line px-2 text-center text-sm font-semibold has-checked:border-2 has-checked:border-fg">
                            <input class="sr-only" type="radio" name="appearance" value="{{ $key }}" @checked($user->appearance === $key)>
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <button class="btn" type="submit">Design speichern</button>
        </form>

        <section class="card flex flex-col gap-3" id="abo">
            <h2 class="text-lg">Kalender-Abo</h2>
            <p class="text-[15px] text-muted">Mit diesem Link erscheinen deine Dienste und Abwesenheiten im eigenen Kalender, mit allem, was eingetragen ist. Der Kalender holt Änderungen selbst ab.</p>
            <input class="field text-sm!" type="text" readonly value="{{ $feedUrl }}" aria-label="Abo-Link" id="feed-url" onfocus="this.select()">
            <div class="flex flex-col gap-2">
                <a class="btn" href="{{ $webcalUrl }}">Im Kalender abonnieren</a>
                <button class="btn-quiet h-12!" type="button"
                        onclick="navigator.clipboard.writeText(document.getElementById('feed-url').value).then(() => { this.textContent = 'Kopiert' })">Link kopieren</button>
            </div>
            <p class="text-sm text-muted">Wer den Link kennt, kann die Dienste lesen. Gib ihn nur an Menschen weiter, denen du vertraust.</p>
            <form method="POST" action="{{ route('settings.feed') }}" onsubmit="return confirm('Neuen Link erstellen? Alle bisherigen Abos hören auf zu aktualisieren.')">
                @csrf
                <button class="btn-danger" type="submit">Link ungültig machen und neu erstellen</button>
            </form>
        </section>

        <section class="card flex flex-col gap-3" id="familie">
            <h2 class="text-lg">Link für Familie und Freunde</h2>
            @if ($familyUrl)
                <p class="text-[15px] text-muted">Zum Weitergeben, ohne Anmeldung. Dein eigenes Abo bleibt davon unberührt.</p>
                <div class="flex flex-col gap-2">
                    <h3 class="text-[15px] font-bold">Übersicht zum Ansehen</h3>
                    <p class="text-sm text-muted">Eine Seite mit deinen nächsten Diensten und einem Kalender zum Blättern, in dem auch die möglichen Dienste stehen.</p>
                    <input class="field text-sm!" type="text" readonly value="{{ $familyPageUrl }}" aria-label="Link zur Übersicht für Familie und Freunde" id="family-page-url" onfocus="this.select()">
                    <button class="btn" type="button"
                            onclick="navigator.clipboard.writeText(document.getElementById('family-page-url').value).then(() => { this.textContent = 'Kopiert' })">Link zur Übersicht kopieren</button>
                    <a class="btn-quiet h-12!" href="{{ $familyPageUrl }}" target="_blank" rel="noopener">Übersicht ansehen</a>
                </div>
                <div class="flex flex-col gap-2 border-t border-line pt-3">
                    <h3 class="text-[15px] font-bold">Abo für den Kalender</h3>
                    <p class="text-sm text-muted">Damit stehen deine festen Dienste im Kalender der Familie.</p>
                    <input class="field text-sm!" type="text" readonly value="{{ $familyUrl }}" aria-label="Abo-Link für Familie und Freunde" id="family-url" onfocus="this.select()">
                    <button class="btn-quiet h-12!" type="button"
                            onclick="navigator.clipboard.writeText(document.getElementById('family-url').value).then(() => { this.textContent = 'Kopiert' })">Abo-Link kopieren</button>
                </div>
                <form method="POST" action="{{ route('settings.family-feed.update') }}" class="flex flex-col gap-3 border-t border-line pt-3">
                    @csrf @method('PUT')
                    <label class="flex items-start gap-3">
                        <input class="mt-0.5 size-5 flex-none accent-[var(--wb-fg)]" type="checkbox" name="planned_only" value="1" @checked($user->family_planned_only)>
                        <span>
                            <span class="block font-semibold">Nur zeigen, was geplant ist</span>
                            <span class="block text-sm text-muted">Gilt für Übersicht und Abo: Krankheitstage bleiben weg, an einem Krankheitstag steht der Dienst da wie geplant. Notizen zeigt die Übersicht nie, das Abo nur ohne dieses Häkchen.</span>
                        </span>
                    </label>
                    <button class="btn-quiet h-12!" type="submit">Speichern</button>
                </form>
                <form method="POST" action="{{ route('settings.family-feed') }}" onsubmit="return confirm('Neue Links erstellen? Die alte Übersicht ist dann nicht mehr erreichbar, und wer den alten Link abonniert hat, bekommt keine Änderungen mehr.')">
                    @csrf
                    <button class="btn-danger" type="submit">Beide Links ungültig machen und neu erstellen</button>
                </form>
                <form method="POST" action="{{ route('settings.family-feed.remove') }}" onsubmit="return confirm('Links löschen? Die Übersicht ist dann nicht mehr erreichbar, und wer das Abo hat, bekommt keine Änderungen mehr.')">
                    @csrf @method('DELETE')
                    <button class="btn-danger" type="submit">Links löschen</button>
                </form>
            @else
                <p class="text-[15px] text-muted">Zum Weitergeben, ohne Anmeldung: eine Übersicht mit deinen nächsten Diensten und einem Kalender zum Blättern, dazu ein Abo für den Kalender der Familie. Beides zeigt auf Wunsch nur, was geplant ist: ohne Krankheitstage und ohne Notizen. Dein eigenes Abo bleibt davon unberührt.</p>
                <form method="POST" action="{{ route('settings.family-feed') }}">
                    @csrf
                    <button class="btn" type="submit">Link erstellen</button>
                </form>
            @endif
        </section>

        <form method="POST" action="{{ route('settings.account') }}" class="card flex flex-col gap-3.5">
            @csrf @method('PUT')
            <h2 class="text-lg">Konto</h2>
            <div>
                <label class="label" for="name">Name</label>
                <input class="field" id="name" name="name" type="text" required value="{{ old('name', $user->name) }}" autocomplete="name">
                @error('name') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="email">E-Mail-Adresse</label>
                <input class="field" id="email" name="email" type="email" required value="{{ old('email', $user->email) }}" autocomplete="email">
                @error('email') <p class="error">{{ $message }}</p> @enderror
            </div>
            <button class="btn" type="submit">Konto speichern</button>
        </form>

        <form method="POST" action="{{ route('settings.password') }}" class="card flex flex-col gap-3.5">
            @csrf @method('PUT')
            <h2 class="text-lg">Passwort ändern</h2>
            <div>
                <label class="label" for="current_password">Aktuelles Passwort</label>
                <input class="field" id="current_password" name="current_password" type="password" required autocomplete="current-password">
                @error('current_password') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="password">Neues Passwort <span class="font-normal text-muted">(mindestens 12 Zeichen)</span></label>
                <input class="field" id="password" name="password" type="password" required autocomplete="new-password">
                @error('password') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="password_confirmation">Neues Passwort wiederholen</label>
                <input class="field" id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password">
            </div>
            <button class="btn" type="submit">Passwort ändern</button>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="btn-quiet h-12! w-full" type="submit">Abmelden</button>
        </form>
    </main>
@endsection
