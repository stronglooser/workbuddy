@extends('layouts.app')

@section('title', 'Abwesenheiten')

@php use App\Models\Absence; @endphp

@section('content')
    @include('partials.page-header', ['title' => 'Abwesenheiten', 'lead' => 'Urlaub, BU-Tage, Krankheit, Lehrgang und freie Tage.'])

    <main class="flex flex-col gap-4">
        <section class="list">
            <a href="{{ route('vacation.index') }}" class="row">
                <span class="text-[15px] font-semibold">Urlaubsplaner</span>
                <span class="ml-auto text-[15px] text-muted">beste Fenster, BU-Tage</span>
                @include('partials.chevron')
            </a>
            <a href="{{ route('wishes.index') }}" class="row">
                <span class="text-[15px] font-semibold">Freiwünsche</span>
                <span class="ml-auto text-[15px] text-muted">vorplanen, auswerten</span>
                @include('partials.chevron')
            </a>
        </section>

        <form method="POST" class="card flex flex-col gap-3.5" id="formular"
              action="{{ $editing ? route('absences.update', $editing->id) : route('absences.store') }}">
            @csrf
            @if ($editing) @method('PUT') @endif
            <h2 class="text-lg">{{ $editing ? 'Abwesenheit ändern' : 'Abwesenheit eintragen' }}</h2>

            <div>
                <label class="label" for="type">Art</label>
                <select class="field" id="type" name="type">
                    @foreach (Absence::TYPES as $key => $label)
                        <option value="{{ $key }}" @selected(old('type', $editing?->type) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('type') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="status">Stand</label>
                <select class="field" id="status" name="status">
                    @foreach (Absence::STATUSES as $key => $label)
                        <option value="{{ $key }}" @selected(old('status', $editing?->status ?? Absence::STATUS_APPROVED) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <p class="mt-1.5 text-sm text-muted">Geplantes und Eingereichtes steht schon im Kalender und zählt im Stundenkonto. Abgelehntes zählt nicht.</p>
                @error('status') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="label" for="starts_on">Von</label>
                    <input class="field" id="starts_on" name="starts_on" type="date" required value="{{ old('starts_on', $editing?->starts_on->format('Y-m-d')) }}">
                    @error('starts_on') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="ends_on">Bis</label>
                    <input class="field" id="ends_on" name="ends_on" type="date" required value="{{ old('ends_on', $editing?->ends_on->format('Y-m-d')) }}">
                    @error('ends_on') <p class="error">{{ $message }}</p> @enderror
                </div>
            </div>
            <label class="flex items-center gap-3 text-[15px] font-semibold">
                <input class="size-5 accent-[var(--wb-fg)]" type="checkbox" name="overnight" value="1" @checked(old('overnight', $editing?->overnight))>
                <span>Lehrgang mit Übernachtung <span class="block text-sm font-normal text-muted">Gilt nur für Lehrgänge. Die Stunden bleiben gleich.</span></span>
            </label>
            <div>
                <label class="label" for="units">Zählt als <span class="font-normal text-muted">(freiwillig)</span></label>
                <input class="field" id="units" name="units" type="number" inputmode="numeric" min="0" max="366" step="1" placeholder="automatisch" value="{{ old('units', $editing?->units) }}">
                <p class="mt-1.5 text-sm text-muted">Urlaub und Krank zählen in Schichten nach deinem Dienstplan, ein Lehrgang in Tagen. Leer lassen, dann rechnet die App. <a class="underline" href="{{ route('rules.show') }}#urlaub">So wird gezählt</a></p>
                @error('units') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="note">Notiz <span class="font-normal text-muted">(freiwillig)</span></label>
                <input class="field" id="note" name="note" type="text" maxlength="500" value="{{ old('note', $editing?->note) }}">
                @error('note') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div class="flex gap-2">
                <button class="btn flex-1" type="submit">Speichern</button>
                @if ($editing)
                    <a class="btn-quiet h-12!" href="{{ route('absences.index') }}">Abbrechen</a>
                @endif
            </div>
        </form>

        @foreach (['Geplant und laufend' => $upcoming, 'Vergangen' => $past, 'Abgelehnt' => $rejected] as $heading => $list)
            @continue($list->isEmpty() && $heading !== 'Geplant und laufend')
            <h2 class="mx-1 mt-1">{{ $heading }}</h2>
            <section class="list">
                @forelse ($list as $absence)
                    <div class="row flex-wrap">
                        <span class="flex min-w-0 flex-col gap-px">
                            <span class="flex flex-wrap items-center gap-2">
                                <span class="text-[15px] font-bold">{{ $absence->label() }}</span>
                                @if ($absence->status !== Absence::STATUS_APPROVED)
                                    @include('partials.status-chip', ['status' => $absence->status, 'label' => $absence->statusLabel()])
                                @endif
                            </span>
                            <span class="text-sm text-muted">
                                {{ $absence->starts_on->isoFormat('D.M.YYYY') }}@if (! $absence->starts_on->equalTo($absence->ends_on)) – {{ $absence->ends_on->isoFormat('D.M.YYYY') }}@endif
                                @php $count = $counts[$absence->id]; @endphp
                                @if ($absence->status === Absence::STATUS_REJECTED)
                                    · {{ $absence->calendarDays() }} {{ $absence->calendarDays() === 1 ? 'Tag' : 'Tage' }}
                                @elseif ($absence->countsShifts())
                                    · {{ $count['units'] }} {{ $count['units'] === 1 ? 'Schicht' : 'Schichten' }}, {{ \App\Models\ShiftType::formatDuration($count['minutes']) }}
                                @elseif ($absence->countsDays())
                                    · {{ $count['units'] }} {{ $count['units'] === 1 ? 'Tag' : 'Tage' }}, {{ \App\Models\ShiftType::formatDuration($count['minutes']) }}
                                @else
                                    · {{ $absence->calendarDays() }} {{ $absence->calendarDays() === 1 ? 'Tag' : 'Tage' }}
                                @endif
                                @if ($absence->units !== null) (eigene Zahl) @endif
                            </span>
                            @if ($absence->note)
                                <span class="text-sm">{{ $absence->note }}</span>
                            @endif
                        </span>
                        <span class="ml-auto flex gap-2">
                            <a class="btn-quiet" href="{{ route('absences.index', ['bearbeiten' => $absence->id]) }}#formular">Ändern</a>
                            <form method="POST" action="{{ route('absences.destroy', $absence->id) }}" onsubmit="return confirm('Abwesenheit löschen?')">
                                @csrf @method('DELETE')
                                <button class="btn-danger" type="submit">Löschen</button>
                            </form>
                        </span>
                    </div>
                @empty
                    <p class="py-4 text-[15px] text-muted">Keine Abwesenheit geplant.</p>
                @endforelse
            </section>
        @endforeach
    </main>
@endsection
