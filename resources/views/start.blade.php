@extends('layouts.app')

@section('title', 'Start')

@php
    use App\Models\ShiftType;

    $running = $next && $next->startsAt->lte($now);

    if ($todayEntry->absence) {
        $todayText = 'heute '.$todayEntry->absence->label();
    } elseif ($todayEntry->hasActiveShift()) {
        $todayText = 'heute Dienst';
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
@endphp

@section('content')
    <header class="flex flex-col gap-[18px]">
        <div class="flex items-center gap-2.5">
            @include('partials.logo', ['draw' => true])
            <span class="text-xl font-extrabold tracking-tight">workbuddy</span>
            <a href="{{ route('shifts.index', ['tag' => $today->format('Y-m-d'), 'neu' => 1]) }}" class="icon-btn-accent ml-auto" aria-label="Dienst eintragen">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M12 5 V19 M5 12 H19"/></svg>
            </a>
        </div>
        <div class="flex flex-col gap-1">
            <h1>Servus, {{ auth()->user()->firstName() }}</h1>
            <p class="text-[15px] text-muted">{{ $today->isoFormat('dddd, D. MMMM') }} · {{ $todayText }}</p>
        </div>
    </header>

    <main class="rise mt-[18px] flex flex-col gap-4">
        <section class="flex flex-col gap-3.5 overflow-hidden rounded-3xl bg-brand p-5 text-on-brand">
            @if ($next)
                <div class="flex flex-col gap-1">
                    <div class="flex items-baseline justify-between">
                        <span class="text-sm font-semibold">{{ $running ? 'Dienst läuft' : 'Nächster Dienst' }}</span>
                        <span class="text-sm font-bold text-brand-hi">{{ $running ? 'noch '.$distance : 'in '.$distance }}</span>
                    </div>
                    <a href="{{ route('shifts.index', ['tag' => $next->date->format('Y-m-d')]) }}" class="text-[32px] leading-tight font-extrabold tracking-tight">
                        {{ $next->date->isoFormat('dd, D. MMMM') }}
                    </a>
                    <span class="font-medium">{{ $next->timeLabel() }} · {{ ShiftType::formatDuration($next->minutes()) }}</span>
                </div>
                @if ($running)
                    @php $elapsed = max(0, min(100, round(abs($next->startsAt->diffInMinutes($now)) / max(1, abs($next->startsAt->diffInMinutes($next->endsAt))) * 100))); @endphp
                    <div class="flex h-1.5 rounded-full bg-on-brand/25" role="img" aria-label="{{ $elapsed }} Prozent des Dienstes vorbei">
                        <span class="bar-fill rounded-full bg-brand-hi" style="width: {{ $elapsed }}%"></span>
                    </div>
                @endif
                <div class="flex flex-wrap items-center gap-2">
                    <span class="chip bg-chip text-on-chip">{{ $next->type->name }}</span>
                    @if ($next->note())
                        <span class="chip bg-chip text-on-chip">{{ Str::limit($next->note(), 24) }}</span>
                    @endif
                </div>
            @else
                <div class="flex flex-col gap-1">
                    <span class="text-sm font-semibold">Nächster Dienst</span>
                    <span class="text-2xl font-extrabold tracking-tight">Kein Dienst eingetragen</span>
                    <a class="font-medium underline" href="{{ route('shifts.index') }}">Dienste im Kalender bestätigen</a>
                </div>
            @endif
            <div class="stripe -mx-5 mt-0.5 -mb-5" aria-hidden="true"></div>
        </section>

        <section aria-label="Diese Woche" class="grid grid-cols-7 gap-1">
            @foreach ($week as $key => $day)
                @php
                    $isToday = $day->date->equalTo($today);
                    $classes = match (true) {
                        $day->hasDutyShift() => 'day-shift',
                        $day->absence?->type === 'fortbildung' => 'day-course',
                        $day->absence !== null => 'day-absence',
                        $day->hasOnlyQuietSideShift() => 'day-side day-side-quiet',
                        $day->hasOnlySideShift() => 'day-side',
                        $day->isPossible() => 'day-possible',
                        default => 'border border-line',
                    };
                @endphp
                <a href="{{ route('shifts.index', ['tag' => $key]) }}" class="flex flex-col items-center gap-1.5"
                   aria-label="{{ $day->date->isoFormat('dddd, D. MMMM') }}{{ $day->hasDutyShift() ? ', Dienst' : '' }}{{ $day->hasOnlySideShift() ? ', '.$day->activeShifts()[0]->type->name : '' }}{{ $day->isPossible() ? ', möglicher Dienst' : '' }}{{ $day->absence ? ', '.$day->absence->label() : '' }}">
                    <span class="text-[13px] {{ $isToday ? 'font-bold' : 'text-muted' }}">{{ $day->date->isoFormat('dd') }}</span>
                    <span class="day {{ $classes }} {{ $isToday ? 'day-today' : '' }}">{{ $day->date->day }}</span>
                </a>
            @endforeach
        </section>

        <section class="card flex flex-col gap-3">
            <div class="flex items-end justify-between gap-3">
                <div class="flex flex-col gap-1">
                    <span class="text-sm text-muted">Dienste im {{ $today->isoFormat('MMMM') }}</span>
                    <span class="text-[42px] leading-none font-extrabold tracking-tight tabular-nums" data-count="{{ $monthCount }}">{{ $monthCount }}</span>
                </div>
                <span class="pb-1 text-sm font-semibold whitespace-nowrap">{{ ShiftType::formatDuration($monthMinutes) }} angerechnet</span>
            </div>
            <div class="flex h-2 rounded bg-soft" role="img" aria-label="{{ $monthDone }} von {{ $monthCount }} Diensten geleistet">
                <span class="bar-fill rounded bg-brand" style="width: {{ $monthCount ? round($monthDone / $monthCount * 100) : 0 }}%"></span>
            </div>
            <span class="text-sm text-muted">{{ $monthDone }} von {{ $monthCount }} vorbei · Jahr {{ $today->year }}: {{ $yearCount }} Dienste, {{ ShiftType::formatDuration($yearMinutes) }} angerechnet</span>
        </section>

        @php
            $accountBooked = $account->done() + $account->planned();
            $accountShare = $account->target() > 0 ? max(0, min(100, round($accountBooked / $account->target() * 100))) : 0;
            $accountOpen = $account->inShifts(abs($account->remaining()));
            $accountOpenText = rtrim(rtrim(number_format($accountOpen, 1, ',', '.'), '0'), ',').' '.($accountOpen == 1 ? 'Schicht' : 'Schichten');
        @endphp
        <a href="{{ route('account.index') }}" class="card flex flex-col gap-3" aria-label="Stundenkonto {{ $today->year }}">
            <div class="flex items-end justify-between gap-3">
                <div class="flex flex-col gap-1">
                    <span class="text-sm text-muted">Jahreskonto {{ $today->year }}</span>
                    <span class="text-2xl leading-none font-extrabold tracking-tight tabular-nums">{{ ShiftType::formatDuration($accountBooked) }} <span class="text-base font-semibold text-muted">von {{ ShiftType::formatDuration($account->target()) }}</span></span>
                </div>
                <span class="flex">@include('partials.chevron')</span>
            </div>
            <div class="flex h-2 rounded bg-soft" aria-hidden="true">
                <span class="bar-fill rounded bg-brand" style="width: {{ $accountShare }}%"></span>
            </div>
            @if ($account->remaining() < 0)
                <div class="flex items-end justify-between gap-3 rounded-2xl bg-soft px-4 py-3">
                    <span class="flex flex-col gap-0.5">
                        <span class="text-sm text-muted">Plusstunden</span>
                        <span class="text-2xl leading-none font-extrabold tracking-tight tabular-nums">+{{ ShiftType::formatDuration(-$account->remaining()) }}</span>
                    </span>
                    <span class="text-right text-sm font-semibold">{{ $accountOpenText }}<br><span class="font-normal text-muted">über dem Soll</span></span>
                </div>
                <span class="text-sm text-muted">
                    @if ($account->overtimeTransfer() > 0)
                        Davon gingen zum Jahresende {{ ShiftType::formatDuration($account->overtimeTransfer()) }} ins Überstundenkonto ·
                    @endif
                    Urlaub {{ $account->vacationUsed() }} von {{ $account->rules->int('vacation_shifts') }}
                </span>
            @else
                <span class="text-sm text-muted">Noch offen: {{ $accountOpenText }} · Urlaub {{ $account->vacationUsed() }} von {{ $account->rules->int('vacation_shifts') }}</span>
            @endif
            @if ($account->forecast()->hasEstimate())
                @php $fcBalance = $account->forecast()->balance(); @endphp
                <span class="flex items-center gap-2 text-sm font-semibold">
                    <span class="live-dot size-2.5 flex-none rounded-full bg-ok" aria-hidden="true"></span>
                    Hochrechnung Jahresende: {{ $fcBalance < 0 ? '−' : '+' }}{{ ShiftType::formatDuration(abs($fcBalance)) }} zum Soll
                </span>
            @endif
        </a>

        <section class="list">
            <a href="{{ route('rules.show') }}" class="row">
                <span class="flex-none text-[15px] font-semibold whitespace-nowrap">Betriebsvereinbarung</span>
                <span class="ml-auto min-w-0 truncate text-[15px] text-muted">einfach erklärt</span>
                @include('partials.chevron')
            </a>
            <a href="{{ route('wishes.index') }}" class="row">
                <span class="flex flex-none items-center gap-2 text-[15px] font-semibold whitespace-nowrap">
                    Freiwünsche
                    @if ($wishMonth->wishes->count() > 0)
                        <span class="rounded-full bg-soft px-2 py-0.5 text-sm tabular-nums" aria-label="{{ $wishMonth->wishes->count() }} {{ $wishMonth->wishes->count() === 1 ? 'Wunsch' : 'Wünsche' }} eingetragen">{{ $wishMonth->wishes->count() }}</span>
                    @endif
                </span>
                <span class="ml-auto min-w-0 truncate text-[15px] text-muted">bis {{ $wishMonth->deadline()->isoFormat('D.M.') }} · {{ $wishMonth->first->isoFormat('MMMM') }}</span>
                @include('partials.chevron')
            </a>
            <a href="{{ route('vacation.index') }}" class="row">
                <span class="flex-none text-[15px] font-semibold whitespace-nowrap">Urlaubsplaner</span>
                <span class="ml-auto min-w-0 truncate text-[15px] text-muted">Urlaub und BU-Tage</span>
                @include('partials.chevron')
            </a>
            <a href="{{ route('absences.index') }}" class="row">
                <span class="flex-none text-[15px] font-semibold whitespace-nowrap">Abwesenheiten</span>
                <span class="ml-auto min-w-0 truncate text-[15px] text-muted">
                    @if ($nextAbsence)
                        {{ $nextAbsence->label() }} {{ $nextAbsence->starts_on->lte($today) ? 'bis '.$nextAbsence->ends_on->isoFormat('D.M.') : 'ab '.$nextAbsence->starts_on->isoFormat('D.M.') }}
                    @else
                        keine geplant
                    @endif
                </span>
                @include('partials.chevron')
            </a>
            <a href="{{ route('settings.index') }}#abo" class="row">
                <span class="flex-none text-[15px] font-semibold whitespace-nowrap">Kalender-Abo</span>
                <span class="ml-auto min-w-0 truncate text-[15px] text-muted">Kalender und Familie</span>
                @include('partials.chevron')
            </a>
        </section>
    </main>
@endsection
