@extends('layouts.app')

@section('title', 'Rückblick')

@php
    use Carbon\CarbonImmutable;

    $duration = function (int $minutes): string {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return match (true) {
            $hours === 0 => "{$rest}\u{a0}Min.",
            $rest === 0 => "{$hours}\u{a0}h",
            default => "{$hours}\u{a0}h {$rest}\u{a0}Min.",
        };
    };
    $count = $review->count();
    $night = $review->nightCount();
    $longest = $review->longest();
    $months = $review->months();
    $vehicleCounts = $review->frequency('vehicle');
    $roleCounts = $review->frequency('role');
    $incomplete = $review->incomplete();
    $duty = $review->duty;
    $exercises = $duty->exercises();
@endphp

@section('content')
    <header class="mb-[18px] flex items-center gap-2">
        <div class="mr-auto flex flex-col gap-1">
            <h1>Rückblick</h1>
            <p class="text-[15px] text-muted">Dienste und Einsätze {{ $review->year }}</p>
        </div>
        <a href="{{ route('review.index', ['jahr' => $review->year - 1]) }}" class="icon-btn" aria-label="Jahr {{ $review->year - 1 }}">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5 L8 12 L15 19"/></svg>
        </a>
        <a href="{{ route('review.index', ['jahr' => $review->year + 1]) }}" class="icon-btn" aria-label="Jahr {{ $review->year + 1 }}">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5 L16 12 L9 19"/></svg>
        </a>
    </header>

    <main class="rise flex flex-col gap-4">
        <section class="flex flex-col gap-3.5 overflow-hidden rounded-3xl bg-brand p-5 text-on-brand">
            <div class="flex flex-col gap-1">
                <span class="text-sm font-semibold">Einsätze {{ $review->year }}</span>
                <span class="text-[42px] leading-none font-extrabold tracking-tight tabular-nums">{{ $count }}</span>
                <span class="font-medium">
                    @if ($count === 0)
                        Noch keine Einsätze aus Nachweisen
                    @else
                        in {{ $review->shiftsWithMissions() }} {{ $review->shiftsWithMissions() === 1 ? 'Dienst' : 'Diensten' }}, zusammen {{ $duration($review->minutes()) }}
                    @endif
                </span>
            </div>
            <dl class="grid grid-cols-3 gap-2 text-sm">
                <div class="flex flex-col"><dt class="opacity-80">Nachts</dt><dd class="text-base font-bold tabular-nums">{{ $night }}</dd></div>
                <div class="flex flex-col"><dt class="opacity-80">Im Schnitt</dt><dd class="text-base font-bold tabular-nums">{{ $count ? $duration($review->averageMinutes()) : 'ohne' }}</dd></div>
                <div class="flex flex-col"><dt class="opacity-80">Längster</dt><dd class="text-base font-bold tabular-nums">{{ $longest ? $duration($longest->minutes()) : 'ohne' }}</dd></div>
            </dl>
            <div class="stripe -mx-5 mt-0.5 -mb-5" aria-hidden="true"></div>
        </section>

        @if ($count === 0 && $review->debriefs->isEmpty())
            <section class="card flex flex-col gap-2 text-[15px]">
                <h2 class="text-lg">Noch keine Einsätze</h2>
                <p>Die Einsätze kommen aus deinen Zeitnachweisen. Sobald für {{ $review->year }} ein Nachweis mit Einsätzen hochgeladen ist, stehen sie hier.</p>
                <a class="btn-quiet self-start" href="{{ route('timesheets.index') }}">Zu den Zeitnachweisen</a>
            </section>
        @endif

        @if ($duty->count() > 0)
            @foreach ([['Wachen', $duty->frequency('station')], ['Fahrzeuge im Dienst', $duty->frequency('vehicle')], ['Funktionen im Dienst', $duty->frequency('role')]] as [$heading, $counts])
                @continue($counts === [])
                <h2 class="mx-1 mt-1">{{ $heading }}</h2>
                <section class="list">
                    @foreach ($counts as $name => $times)
                        <div class="row">
                            <span class="min-w-0 truncate text-[15px] font-semibold">{{ $name }}</span>
                            <span class="ml-auto text-[15px] whitespace-nowrap tabular-nums">{{ $times }} <span class="text-muted">{{ $times === 1 ? 'Dienst' : 'Dienste' }}</span></span>
                        </div>
                    @endforeach
                </section>
            @endforeach

            @if ($exercises !== [])
                <h2 class="mx-1 mt-1">Übungen</h2>
                <section class="list">
                    @foreach ($exercises as $name => $data)
                        <div class="row">
                            <span class="min-w-0 truncate text-[15px] font-semibold">{{ $name }}</span>
                            <span class="ml-auto text-[15px] whitespace-nowrap tabular-nums">{{ $data['count'] }}@if ($data['pa'] > 0) <span class="text-muted">· {{ $data['pa'] }} unter PA</span>@endif</span>
                        </div>
                    @endforeach
                </section>
                <p class="mx-1 text-sm text-muted">Zusammen {{ $duty->exerciseCount() === 1 ? 'eine Übung' : $duty->exerciseCount().' Übungen' }}, davon {{ $duty->paCount() }} unter PA.</p>
            @endif
        @endif

        @if ($duty->open > 0)
            <p class="mx-1 text-sm text-muted">{{ $duty->count() > 0 ? 'Gezählt sind Dienste mit Einteilung.' : 'Wache, Fahrzeug, Funktion und Übungen trägst du am Dienst ein.' }} Bei {{ $duty->open === 1 ? 'einem Dienst' : "{$duty->open} Diensten" }} bis heute fehlt sie noch: Tippe im <a class="font-semibold underline" href="{{ route('shifts.index') }}">Kalender</a> auf den Tag und dann auf „Einteilung eintragen“.</p>
        @endif

        @if ($review->lateEnds !== [])
            <h2 class="mx-1 mt-1">Verspätetes Dienstende</h2>
            <section class="list">
                @foreach ($review->lateEnds as $late)
                    <div class="row items-start!">
                        <span class="mt-1.5 size-2.5 flex-none rounded-full bg-warn" aria-hidden="true"></span>
                        <span class="flex min-w-0 flex-col gap-px">
                            <span class="text-[15px] font-semibold">Dienst vom {{ $late['date']->isoFormat('dd, D. MMMM') }}</span>
                            <span class="text-sm text-muted">{{ $late['text'] }}</span>
                        </span>
                    </div>
                @endforeach
            </section>
            <p class="mx-1 text-sm text-muted">Ob du die Mehrarbeit schon beantragt hast, weiß die App nicht. Die Regel dazu steht in der <a class="font-semibold underline" href="{{ route('rules.show') }}">Betriebsvereinbarung</a>.</p>
        @endif

        @if ($count > 0 || $review->debriefs->isNotEmpty())
            <h2 class="mx-1 mt-1">Monate</h2>
            <section class="list">
                @foreach ($months as $month => $data)
                    <a href="#monat-{{ $month }}" class="row">
                        <span class="text-[15px] font-semibold">{{ CarbonImmutable::create($review->year, $month, 1)->isoFormat('MMMM') }}</span>
                        <span class="ml-auto text-right text-[15px] tabular-nums {{ $data['count'] > 0 ? '' : 'text-muted' }}">
                            {{ $data['count'] }}
                            @if ($data['count'] > 0)
                                <span class="text-muted">· {{ $duration($data['minutes']) }}{{ $data['night'] > 0 ? " · {$data['night']} nachts" : '' }}</span>
                            @endif
                        </span>
                    </a>
                @endforeach
            </section>
            <p class="mx-1 text-sm text-muted">Ein Einsatz zählt in dem Monat, in dem sein Dienst begann. Als nachts gilt, was zwischen {{ $review->night[0] }} und {{ $review->night[1] }} Uhr beginnt. Auf die Stunden im Jahreskonto haben Einsätze keinen Einfluss.</p>

            @foreach ([['Fahrzeuge bei Einsätzen', $vehicleCounts], ['Funktionen bei Einsätzen', $roleCounts]] as [$heading, $counts])
                @continue($counts === [])
                <h2 class="mx-1 mt-1">{{ $heading }}</h2>
                <section class="list">
                    @foreach ($counts as $name => $times)
                        <div class="row">
                            <span class="min-w-0 truncate text-[15px] font-semibold">{{ $name }}</span>
                            <span class="ml-auto text-[15px] tabular-nums">{{ $times }}</span>
                        </div>
                    @endforeach
                </section>
            @endforeach

            @if ($incomplete > 0)
                <p class="mx-1 text-sm text-muted">Bei {{ $incomplete === 1 ? 'einem Einsatz fehlt' : "{$incomplete} Einsätzen fehlen" }} noch Fahrzeug oder Funktion. Beides steht nicht im Nachweis: Trag die Einteilung am Dienst ein, dann gilt sie für seine Einsätze, oder tippe unten einen Einsatz an.</p>
            @endif

            <datalist id="fahrzeuge">@foreach ($vehicles as $name)<option value="{{ $name }}">@endforeach</datalist>
            <datalist id="funktionen">@foreach ($roles as $name)<option value="{{ $name }}">@endforeach</datalist>

            @foreach ($months as $month => $data)
                @continue($data['count'] === 0 && $data['debriefs']->isEmpty())
                <h2 class="mx-1 mt-1 scroll-mt-4" id="monat-{{ $month }}">{{ CarbonImmutable::create($review->year, $month, 1)->isoFormat('MMMM') }}</h2>
                <section class="list">
                    @foreach ($data['missions'] as $mission)
                        @php
                            $failed = (int) old('mission') === $mission->id;
                            $fromDuty = ['vehicle' => $review->inherited($mission, 'vehicle'), 'role' => $review->inherited($mission, 'role')];
                            $inherits = (blank($mission->vehicle) && filled($fromDuty['vehicle'])) || (blank($mission->role) && filled($fromDuty['role']));
                        @endphp
                        <details class="border-b border-line py-3 last:border-b-0 scroll-mt-4" id="einsatz-{{ $mission->id }}" @if ($failed) open @endif>
                            <summary class="flex cursor-pointer items-start gap-3">
                                <span class="flex min-w-0 flex-col gap-px">
                                    <span class="text-[15px] font-semibold">{{ $mission->starts_at->isoFormat('dd, D.M.') }} · {{ $mission->starts_at->format('H:i') }} bis {{ $mission->ends_at->format('H:i') }} Uhr</span>
                                    <span class="text-sm text-muted">
                                        {{ collect([$review->value($mission, 'vehicle'), $review->value($mission, 'role')])->filter()->implode(' · ') ?: 'Fahrzeug und Funktion offen' }}{{ $inherits ? ' · wie im Dienst' : '' }}{{ $mission->startsAtNight($review->night) ? ' · nachts' : '' }}
                                    </span>
                                    @if ($mission->note)
                                        <span class="text-sm">{{ $mission->note }}</span>
                                    @endif
                                </span>
                                <span class="ml-auto text-[15px] whitespace-nowrap tabular-nums">{{ $duration($mission->minutes()) }}</span>
                            </summary>
                            <form method="POST" action="{{ route('review.missions.update', $mission->id) }}" class="mt-3 flex flex-col gap-3">
                                @csrf @method('PUT')
                                <input type="hidden" name="mission" value="{{ $mission->id }}">
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="label" for="vehicle-{{ $mission->id }}">Fahrzeug</label>
                                        <input class="field" id="vehicle-{{ $mission->id }}" name="vehicle" type="text" maxlength="60" list="fahrzeuge" autocomplete="off" placeholder="{{ $fromDuty['vehicle'] }}" value="{{ $failed ? old('vehicle') : $mission->vehicle }}">
                                    </div>
                                    <div>
                                        <label class="label" for="role-{{ $mission->id }}">Funktion</label>
                                        <input class="field" id="role-{{ $mission->id }}" name="role" type="text" maxlength="60" list="funktionen" autocomplete="off" placeholder="{{ $fromDuty['role'] }}" value="{{ $failed ? old('role') : $mission->role }}">
                                    </div>
                                </div>
                                @if (filled($fromDuty['vehicle']) || filled($fromDuty['role']))
                                    <p class="text-sm text-muted">Leer gelassen gilt die Einteilung des Dienstes. Trag nur ein, was bei diesem Einsatz anders war.</p>
                                @endif
                                <div>
                                    <label class="label" for="note-{{ $mission->id }}">Notiz</label>
                                    <input class="field" id="note-{{ $mission->id }}" name="note" type="text" maxlength="500" placeholder="Stichwort, Besonderheit" value="{{ $failed ? old('note') : $mission->note }}">
                                </div>
                                @if ($failed)
                                    @foreach ($errors->all() as $message) <p class="error">{{ $message }}</p> @endforeach
                                @endif
                                <button class="btn-quiet self-start" type="submit">Speichern</button>
                            </form>
                        </details>
                    @endforeach
                    @foreach ($data['debriefs'] as $debrief)
                        <div class="row">
                            <span class="flex min-w-0 flex-col gap-px">
                                <span class="text-[15px] font-semibold">Nachbesprechung</span>
                                <span class="text-sm text-muted">{{ $debrief->starts_at->isoFormat('dd, D.M.') }} · {{ $debrief->starts_at->format('H:i') }} bis {{ $debrief->ends_at->format('H:i') }} Uhr</span>
                            </span>
                            <span class="ml-auto text-[15px] whitespace-nowrap tabular-nums">{{ $duration($debrief->minutes()) }}</span>
                        </div>
                    @endforeach
                </section>
            @endforeach
            <p class="mx-1 text-sm text-muted">Die Zeiten kommen aus dem Nachweis. Was du einträgst, bleibt stehen, auch wenn du einen Monat neu hochlädst. Nachbesprechungen stehen getrennt und sind oben nicht mitgezählt.</p>
        @endif
    </main>
@endsection
