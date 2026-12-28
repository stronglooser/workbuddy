@extends('layouts.base')

@section('title', 'Dienste '.$name)

@php
    use App\Models\ShiftType;

    $next = $upcoming[0] ?? null;
    $running = $next && $next->startsAt->lte($now);

    if ($todayEntry->absence) {
        $todayText = 'heute '.$todayEntry->absence;
    } elseif ($todayEntry->shifts !== [] || $running) {
        $todayText = 'heute im Dienst';
    } elseif ($todayEntry->isPossible()) {
        $todayText = 'heute vielleicht Dienst';
    } else {
        $todayText = 'heute frei';
    }

    if ($next) {
        $minutes = (int) abs($now->diffInMinutes($running ? $next->endsAt : $next->startsAt));
        $distance = match (true) {
            $minutes < 90 => $minutes.' Min.',
            $minutes < 48 * 60 => round($minutes / 60).' Std.',
            default => round($minutes / 1440).' Tagen',
        };
    }

    // Tag eines Dienstes in Worten: heute, morgen oder das Datum.
    $dayName = fn ($date) => match (true) {
        $date->equalTo($today) => 'Heute',
        $date->equalTo($today->addDay()) => 'Morgen',
        default => $date->isoFormat('dd, D. MMMM'),
    };

    // Ende eines Dienstes: bei Diensten über Nacht mit Wochentag.
    $span = fn ($shift) => $shift->startsAt->format('H:i').' – '
        .($shift->endsAt->isSameDay($shift->startsAt) ? '' : $shift->endsAt->isoFormat('dd').' ')
        .$shift->endsAt->format('H:i');

    $monthDays = array_filter($days, fn ($day) => $day->date->isSameMonth($first));
    $entries = array_filter($monthDays, fn ($day) => ! $day->isEmpty());
    $has = fn (callable $test) => array_filter($monthDays, $test) !== [];
@endphp

@section('body')
    <div class="mx-auto flex min-h-dvh w-full max-w-[30rem] flex-col gap-4 px-4 pt-[max(1.25rem,env(safe-area-inset-top))] pb-[max(2.5rem,env(safe-area-inset-bottom))]">
        <header class="flex flex-col gap-[18px]">
            <div class="flex items-center gap-2.5">
                @include('partials.logo')
                <span class="text-xl font-extrabold tracking-tight">workbuddy</span>
            </div>
            <div class="flex flex-col gap-1">
                <h1>Dienste von {{ $name }}</h1>
                <p class="text-[15px] text-muted">{{ $today->isoFormat('dddd, D. MMMM') }} · {{ $todayText }}</p>
            </div>
        </header>

        <main class="rise flex flex-col gap-4">
            <section class="flex flex-col gap-1 rounded-3xl bg-brand p-5 text-on-brand" aria-label="Nächster Dienst">
                @if ($next)
                    <div class="flex items-baseline justify-between">
                        <span class="text-sm font-semibold">{{ $running ? 'Dienst läuft' : 'Nächster Dienst' }}</span>
                        <span class="text-sm font-bold text-brand-hi">{{ $running ? 'noch '.$distance : 'in '.$distance }}</span>
                    </div>
                    <span class="text-[32px] leading-tight font-extrabold tracking-tight">{{ $next->date->isoFormat('dd, D. MMMM') }}</span>
                    <span class="font-medium">{{ $next->type->name }} · {{ $span($next) }}</span>
                @else
                    <span class="text-sm font-semibold">Nächster Dienst</span>
                    <span class="text-2xl leading-tight font-extrabold tracking-tight">Noch keiner eingetragen</span>
                @endif
            </section>

            @if (count($upcoming) > 1)
                <section aria-labelledby="naechste">
                    <h2 id="naechste" class="mx-1 mb-2">Danach</h2>
                    <ul class="list">
                        @foreach (array_slice($upcoming, 1) as $shift)
                            <li class="row">
                                <span class="flex flex-col">
                                    <span class="font-bold">{{ $dayName($shift->date) }}</span>
                                    <span class="text-sm text-muted">{{ $shift->type->name }}</span>
                                </span>
                                <span class="ml-auto text-right text-sm font-semibold whitespace-nowrap">{{ $span($shift) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section id="kalender" aria-label="Kalender {{ $first->isoFormat('MMMM YYYY') }}" class="card flex scroll-mt-4 flex-col gap-3 p-4!">
                <div class="flex items-center gap-2">
                    <h2 class="mr-auto text-xl! font-extrabold! tracking-tight">{{ $first->isoFormat('MMMM YYYY') }}</h2>
                    @if ($previousUrl)
                        <a href="{{ $previousUrl }}" class="icon-btn" aria-label="Vorheriger Monat">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5 L8 12 L15 19"/></svg>
                        </a>
                    @endif
                    @if ($nextUrl)
                        <a href="{{ $nextUrl }}" class="icon-btn" aria-label="Nächster Monat">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5 L16 12 L9 19"/></svg>
                        </a>
                    @endif
                </div>

                <div class="grid grid-cols-7 justify-items-center gap-y-1.5">
                    @foreach (['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'] as $weekday)
                        <span class="text-[13px] text-muted" aria-hidden="true">{{ $weekday }}</span>
                    @endforeach

                    @foreach ($days as $day)
                        @if (! $day->date->isSameMonth($first))
                            <span></span>
                            @continue
                        @endif
                        <span role="img" aria-label="{{ $day->label() }}"
                              class="day {{ $day->cssClass() }} {{ $day->date->equalTo($today) ? 'day-today' : '' }} {{ $day->holiday ? 'day-holiday' : '' }}">{{ $day->date->day }}</span>
                    @endforeach
                </div>

                <div class="flex flex-wrap gap-x-4 gap-y-1 pt-0.5 text-xs text-muted">
                    <span class="inline-flex items-center gap-1.5"><span class="size-3.5 rounded-full bg-brand"></span>Dienst</span>
                    @if ($has(fn ($day) => $day->isPossible()))
                        <span class="inline-flex items-center gap-1.5"><span class="size-3.5 rounded-full border-2 border-brand"></span>Möglich</span>
                    @endif
                    @if ($first->isSameMonth($today))
                        <span class="inline-flex items-center gap-1.5"><span class="size-3.5 rounded-full" style="background: var(--wb-today-bg); border: 2px solid var(--wb-today-line)"></span>Heute</span>
                    @endif
                    @if ($has(fn ($day) => $day->absence !== null && ! $day->course))
                        <span class="inline-flex items-center gap-1.5"><span class="size-3.5 rounded-full bg-soft"></span>Abwesend</span>
                    @endif
                    @if ($has(fn ($day) => $day->course))
                        <span class="inline-flex items-center gap-1.5"><span class="size-3.5 rounded-full border-2 border-dashed border-fg"></span>Lehrgang</span>
                    @endif
                    @if ($has(fn ($day) => $day->shifts !== [] && ! $day->hasDuty()))
                        <span class="inline-flex items-center gap-1.5"><span class="size-3.5 rounded-full border-2 border-dotted border-muted"></span>Nebendienst</span>
                    @endif
                    @if ($has(fn ($day) => $day->holiday !== null))
                        <span class="inline-flex items-center gap-1.5"><span class="h-[3px] w-3.5 rounded-full bg-danger"></span>Feiertag</span>
                    @endif
                </div>

                @if ($has(fn ($day) => $day->isPossible()))
                    <p class="text-sm text-muted">Mögliche Tage sind noch nicht bestätigt: Dort kann ein Dienst kommen, muss aber nicht.</p>
                @endif

                @if ($todayUrl)
                    <a href="{{ $todayUrl }}" class="btn-quiet self-start">Zu heute</a>
                @endif
            </section>

            <section aria-labelledby="monat">
                <h2 id="monat" class="mx-1 mb-2">Im {{ $first->isoFormat('MMMM') }}</h2>
                @if ($entries === [])
                    <p class="card text-[15px] text-muted">In diesem Monat ist nichts eingetragen.</p>
                @else
                    <ul class="list">
                        @foreach ($entries as $day)
                            <li class="row {{ $day->date->lt($today) ? 'text-muted' : '' }}">
                                <span class="w-[5.5rem] flex-none font-bold">{{ $day->date->isoFormat('dd, D.M.') }}</span>
                                <span class="flex min-w-0 flex-col gap-0.5">
                                    @foreach ($day->shifts as $shift)
                                        <span><span class="font-semibold">{{ $shift->type->name }}</span> <span class="text-sm text-muted whitespace-nowrap">{{ $span($shift) }}</span></span>
                                    @endforeach
                                    @if ($day->absence)
                                        <span class="font-semibold">{{ $day->absence }}</span>
                                    @endif
                                    @foreach ($day->possible as $shift)
                                        <span class="text-muted">Möglich: {{ $shift->type->name }} <span class="text-sm whitespace-nowrap">{{ $span($shift) }}</span></span>
                                    @endforeach
                                    @if ($day->holiday)
                                        <span class="text-sm text-muted">{{ $day->holiday }}</span>
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <p class="mx-1 text-sm text-muted">Diese Seite zeigt immer den aktuellen Stand. Am einfachsten legst du sie dir auf den Home-Bildschirm.</p>
        </main>
    </div>
@endsection
