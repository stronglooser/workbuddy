@extends('layouts.app')

@section('title', 'Listen')

@php use App\Models\DutyOption; @endphp

@section('content')
    @include('partials.page-header', ['title' => 'Listen', 'back' => route('settings.index'), 'lead' => 'Wachen, Fahrzeuge, Funktionen und Übungsarten für die Einteilung am Dienst.'])

    <main class="flex flex-col gap-4">
        @foreach (DutyOption::KINDS as $kind => [$heading, $single])
            @php
                $bag = $errors->getBag("neu-{$kind}");
                $new = ($kind === 'vehicle' ? 'Neues ' : 'Neue ').$single;
            @endphp
            <h2 class="mx-1 mt-1 scroll-mt-4" id="{{ $kind }}">{{ $heading }}</h2>
            <section class="list">
                @forelse ($lists->get($kind, []) as $option)
                    @if ($editing?->id === $option->id)
                        <div class="flex flex-col gap-3 border-b border-line py-3 last:border-b-0" id="formular">
                            <form method="POST" action="{{ route('duty-options.update', $option->id) }}" class="flex flex-col gap-3">
                                @csrf @method('PUT')
                                <div>
                                    <label class="label" for="name-{{ $option->id }}">{{ $single }} umbenennen</label>
                                    <input class="field" id="name-{{ $option->id }}" name="name" type="text" maxlength="60" required value="{{ old('name', $option->name) }}">
                                    @error('name') <p class="error">{{ $message }}</p> @enderror
                                </div>
                                <div class="flex gap-2">
                                    <button class="btn flex-1" type="submit">Speichern</button>
                                    <a class="btn-quiet h-12!" href="{{ route('duty-options.index') }}#{{ $kind }}">Abbrechen</a>
                                </div>
                                <p class="text-sm text-muted">Der neue Name gilt auch für alles, was du schon eingetragen hast.</p>
                            </form>
                            <form method="POST" action="{{ route('duty-options.destroy', $option->id) }}">
                                @csrf @method('DELETE')
                                <button class="btn-danger" type="submit">Aus der Liste nehmen</button>
                            </form>
                        </div>
                    @else
                        <div class="row">
                            <span class="min-w-0 truncate text-[15px] font-semibold">{{ $option->name }}</span>
                            <a class="btn-quiet ml-auto" href="{{ route('duty-options.index', ['bearbeiten' => $option->id]) }}#formular" aria-label="{{ $option->name }} ändern">Ändern</a>
                        </div>
                    @endif
                @empty
                    <p class="py-4 text-[15px] text-muted">Noch kein Eintrag.</p>
                @endforelse
            </section>
            <form method="POST" action="{{ route('duty-options.store') }}" class="flex flex-col gap-1.5">
                @csrf
                <input type="hidden" name="kind" value="{{ $kind }}">
                <div class="flex gap-2">
                    <label class="sr-only" for="neu-{{ $kind }}">{{ $new }}</label>
                    <input class="field flex-1" id="neu-{{ $kind }}" name="name" type="text" maxlength="60" required placeholder="{{ $new }}" value="{{ $bag->any() ? old('name') : '' }}">
                    <button class="btn-quiet h-12!" type="submit">Hinzufügen</button>
                </div>
                @foreach ($bag->all() as $message) <p class="error">{{ $message }}</p> @endforeach
            </form>
        @endforeach

        <p class="mx-1 text-sm text-muted">Die Listen starten mit üblichen Begriffen. Nimmst du einen Eintrag heraus, bleibt er an bisherigen Diensten und Einsätzen stehen.</p>
    </main>
@endsection
