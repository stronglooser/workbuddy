@extends('layouts.app')

@section('title', 'Arbeitsfahrten')

@php
    use Carbon\CarbonImmutable;

    $n = fn (float $value) => rtrim(rtrim(number_format($value, 1, ',', '.'), '0'), ',');
    $trips = $log->trips();
    $out = count($log->waysOut);
    $back = count($log->waysBack);
    $courseDays = $log->courseDays();
@endphp

@section('content')
    <header class="mb-[18px] flex items-center gap-2">
        <div class="mr-auto flex flex-col gap-1">
            <h1>Arbeitsfahrten</h1>
            <p class="text-[15px] text-muted">Für die Steuererklärung {{ $log->year }}</p>
        </div>
        <a href="{{ route('commute.index', ['jahr' => $log->year - 1]) }}" class="icon-btn" aria-label="Jahr {{ $log->year - 1 }}">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5 L8 12 L15 19"/></svg>
        </a>
        <a href="{{ route('commute.index', ['jahr' => $log->year + 1]) }}" class="icon-btn" aria-label="Jahr {{ $log->year + 1 }}">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5 L16 12 L9 19"/></svg>
        </a>
    </header>

    <main class="rise flex flex-col gap-4">
        <section class="flex flex-col gap-3.5 overflow-hidden rounded-3xl bg-brand p-5 text-on-brand">
            <div class="flex flex-col gap-1">
                <span class="text-sm font-semibold">Fahrten zur Arbeit{{ $log->isRunning() ? ', Stand heute' : '' }}</span>
                <span class="text-[42px] leading-none font-extrabold tracking-tight tabular-nums">{{ $n($trips) }}</span>
                <span class="font-medium">{{ $trips == 1 ? 'Fahrt' : 'Fahrten' }} mit Hin- und Rückweg</span>
            </div>
            <dl class="grid grid-cols-3 gap-2 text-sm">
                <div class="flex flex-col"><dt class="opacity-80">Hinwege</dt><dd class="text-base font-bold tabular-nums">{{ $out }}</dd></div>
                <div class="flex flex-col"><dt class="opacity-80">Rückwege</dt><dd class="text-base font-bold tabular-nums">{{ $back }}</dd></div>
                <div class="flex flex-col"><dt class="opacity-80">Lehrgangstage</dt><dd class="text-base font-bold tabular-nums">{{ $courseDays }}</dd></div>
            </dl>
            <div class="stripe -mx-5 mt-0.5 -mb-5" aria-hidden="true"></div>
        </section>

        <section class="card flex flex-col gap-2 text-[15px]">
            <h2 class="text-lg">So wird gezählt</h2>
            <p>Ein Dienst ist eine Fahrt: hin am Tag des Dienstbeginns, zurück am Tag des Dienstendes. Beim 24-Stunden-Dienst liegt der Rückweg am nächsten Morgen, zusammen bleibt es eine Fahrt.</p>
            <p>Es zählen nur Dienste, die stattgefunden haben: bestätigt, nicht abgesagt und nicht später als heute. Urlaub, Krankheit, BU-Tage und Dienstarten ohne Fahrt bleiben außen vor.</p>
            @if ($out !== $back)
                <p>Hin- und Rückwege sind ungleich, weil ein Dienst über den Jahreswechsel reicht oder gerade läuft. Jeder einzelne Weg zählt als halbe Fahrt in dem Jahr, in dem er gefahren wurde.</p>
            @endif
            <p class="text-sm text-muted">Das ist eine Zählhilfe für dich und dein Steuerbüro, keine Steuerberatung. Welche Dienstarten mit Fahrt zählen, stellst du unter <a class="font-semibold underline" href="{{ route('shift-types.index') }}">Dienstarten</a> ein.</p>
        </section>

        <h2 class="mx-1 mt-1">Dienste mit Fahrt</h2>
        <section class="list">
            @forelse ($log->byType as $name => $count)
                <div class="row">
                    <span class="text-[15px] font-semibold">{{ $name }}</span>
                    <span class="ml-auto text-[15px] tabular-nums">{{ $count }}</span>
                </div>
            @empty
                <p class="py-4 text-[15px] text-muted">Für {{ $log->year }} sind noch keine Dienste mit Fahrt eingetragen.</p>
            @endforelse
        </section>

        <h2 class="mx-1 mt-1">Lehrgänge</h2>
        <section class="list">
            @forelse ($log->courses as $course)
                <div class="row">
                    <span class="flex min-w-0 flex-col gap-px">
                        <span class="truncate text-[15px] font-semibold">{{ $course['absence']->label() }}</span>
                        <span class="text-sm text-muted">
                            {{ $course['absence']->starts_on->isoFormat('D. MMMM') }}@if (! $course['absence']->starts_on->equalTo($course['absence']->ends_on)) bis {{ $course['absence']->ends_on->isoFormat('D. MMMM') }}@endif
                        </span>
                    </span>
                    <span class="ml-auto text-[15px] whitespace-nowrap tabular-nums">{{ $course['days'] }} {{ $course['days'] === 1 ? 'Tag' : 'Tage' }}</span>
                </div>
            @empty
                <p class="py-4 text-[15px] text-muted">Keine Lehrgänge in {{ $log->year }}.</p>
            @endforelse
        </section>
        <p class="mx-1 text-sm text-muted">Lehrgänge stehen getrennt und sind oben nicht mitgezählt. Findet ein Lehrgang an einem anderen Ort statt, kann er als Dienstreise gelten. Das klärt dein Steuerbüro.</p>

        @if ($log->businessTrips !== [])
            <h2 class="mx-1 mt-1">Dienstreisen</h2>
            <section class="list">
                @foreach ($log->businessTrips as $trip)
                    <div class="row">
                        <span class="text-[15px] font-semibold">{{ $trip->startsAt->isoFormat('dd, D. MMMM') }}</span>
                        <span class="ml-auto text-[15px] whitespace-nowrap text-muted tabular-nums">{{ $trip->startsAt->format('H:i') }} bis {{ $trip->endsAt->format('H:i') }} Uhr</span>
                    </div>
                @endforeach
            </section>
            <p class="mx-1 text-sm text-muted">{{ count($log->businessTrips) === 1 ? 'Ein Tag' : count($log->businessTrips).' Tage' }} auf Dienstreise. Der Weg ist ein anderer als zur Arbeit, deshalb stehen sie getrennt und sind oben nicht mitgezählt.</p>
        @endif

        <h2 class="mx-1 mt-1">Monate</h2>
        <section class="list">
            @foreach ($log->months() as $month => $count)
                <a href="{{ route('shifts.index', ['monat' => sprintf('%d-%02d', $log->year, $month)]) }}" class="row">
                    <span class="text-[15px] font-semibold">{{ CarbonImmutable::create($log->year, $month, 1)->isoFormat('MMMM') }}</span>
                    <span class="ml-auto text-[15px] tabular-nums {{ $count > 0 ? '' : 'text-muted' }}">{{ $n($count) }}</span>
                </a>
            @endforeach
        </section>

        @if ($out > 0)
            <details class="card">
                <summary class="cursor-pointer text-[15px] font-semibold">Alle Tage mit Hinweg</summary>
                <p class="mt-3 text-[15px] leading-relaxed tabular-nums">{{ collect($log->waysOut)->map(fn ($date) => $date->format('d.m.'))->implode(' · ') }}</p>
            </details>
        @endif
    </main>
@endsection
