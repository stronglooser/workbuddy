@extends('layouts.app')

@section('title', 'Stundenkonto')

@php
    use App\Account\Entry;
    use App\Models\ShiftType;
    use Carbon\CarbonImmutable;

    $h = fn (int $minutes) => ShiftType::formatDuration($minutes);
    $n = fn (float $value) => rtrim(rtrim(number_format($value, 1, ',', '.'), '0'), ',');

    $rules = $account->rules;
    $target = $account->target();
    $done = $account->done();
    $planned = $account->planned();
    $remaining = $account->remaining();
    $voluntary = $account->done(ShiftType::ACCOUNT_VOLUNTARY) + $account->planned(ShiftType::ACCOUNT_VOLUNTARY);
    $share = fn (int $minutes) => $target > 0 ? max(0, min(100, round($minutes / $target * 100, 1))) : 0;
    $notes = $account->notes();
    $current = $account->year === $today->year;
    $ampel = [
        'gruen' => ['Grün', 'bg-ok', 'Das Konto ist im Soll. Du wirst regulär verplant.'],
        'gelb' => ['Gelb', 'bg-warn', 'Das Konto hat ein geringes Minus. Der Dienstplaner spricht dich darauf an.'],
        'rot' => ['Rot', 'bg-danger', 'Das Konto ist im Minus. Die Dienstplaner greifen in deine Freizeitplanung ein, Tausch nur noch eins zu eins.'],
    ][$account->ampel()];
    $needed = $account->neededPerMonth();
    $balance = $account->yearEndBalance();
@endphp

@section('content')
    <header class="mb-[18px] flex items-center gap-2">
        <div class="mr-auto flex flex-col gap-1">
            <h1>Stundenkonto</h1>
            <p class="text-[15px] text-muted">Jahresarbeitszeit {{ $account->year }}</p>
        </div>
        <a href="{{ route('account.index', ['jahr' => $account->year - 1]) }}" class="icon-btn" aria-label="Jahr {{ $account->year - 1 }}">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5 L8 12 L15 19"/></svg>
        </a>
        <a href="{{ route('account.index', ['jahr' => $account->year + 1]) }}" class="icon-btn" aria-label="Jahr {{ $account->year + 1 }}">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5 L16 12 L9 19"/></svg>
        </a>
    </header>

    <main class="rise flex flex-col gap-4">
        <section class="flex flex-col gap-3.5 overflow-hidden rounded-3xl bg-brand p-5 text-on-brand">
            <div class="flex flex-col gap-1">
                <span class="text-sm font-semibold">{{ $remaining >= 0 ? 'Noch offen bis Jahresende' : 'Über dem Jahressoll' }}</span>
                <span class="text-[42px] leading-none font-extrabold tracking-tight tabular-nums">{{ $h(abs($remaining)) }}</span>
                <span class="font-medium">
                    das sind {{ $n($account->inShifts(abs($remaining))) }} {{ $account->inShifts(abs($remaining)) == 1 ? 'Schicht' : 'Schichten' }},
                    wenn alles so kommt wie eingetragen
                </span>
            </div>
            <div class="flex h-2 overflow-hidden rounded-full bg-on-brand/25" role="img"
                 aria-label="{{ $h($done) }} gebucht, {{ $h($planned) }} geplant, Soll {{ $h($target) }}">
                <span class="bg-brand-hi" style="width: {{ $share($done) }}%"></span>
                <span class="bg-brand-hi/50" style="width: {{ min(100 - $share($done), $share($planned)) }}%"></span>
            </div>
            <dl class="grid grid-cols-3 gap-2 text-sm">
                <div class="flex flex-col"><dt class="opacity-80">Soll</dt><dd class="text-base font-bold tabular-nums">{{ $h($target) }}</dd></div>
                <div class="flex flex-col"><dt class="opacity-80">{{ $current ? 'Bis heute' : 'Gebucht' }}</dt><dd class="text-base font-bold tabular-nums">{{ $h($done) }}</dd></div>
                <div class="flex flex-col"><dt class="opacity-80">Geplant</dt><dd class="text-base font-bold tabular-nums">{{ $h($planned) }}</dd></div>
            </dl>
            <div class="stripe -mx-5 mt-0.5 -mb-5" aria-hidden="true"></div>
        </section>

        <a href="{{ route('rules.show') }}#ampel" class="card flex flex-col gap-2" aria-label="Ampel: {{ $ampel[0] }}">
            <span class="flex items-center gap-2.5">
                <span class="size-4 flex-none rounded-full {{ $ampel[1] }}" aria-hidden="true"></span>
                <span class="text-lg font-bold">Ampel: {{ $ampel[0] }}</span>
                <span class="ml-auto flex">@include('partials.chevron')</span>
            </span>
            <span class="text-[15px]">{{ $ampel[2] }}</span>
            <span class="text-sm text-muted">
                @if ($needed !== null)
                    Für das Soll brauchst du ab {{ CarbonImmutable::create($account->year, $account->plannedThroughMonth() + 1, 1)->isoFormat('MMMM') }} im Schnitt {{ $h(max(0, $needed)) }} je Monat, Urlaub und Feiertage eingerechnet. Grün ist es bis {{ $rules->text('ampel_green_hours') }}, gelb bis {{ $rules->text('ampel_yellow_hours') }} Stunden.
                @else
                    Alle Monate des Jahres sind eingetragen.
                @endif
            </span>
        </a>

        @if ($notes !== [])
            <section class="card flex flex-col gap-2.5" aria-label="Hinweise">
                <h2 class="text-lg">Passt nicht zu den Regeln</h2>
                <ul class="flex flex-col gap-2 text-[15px]">
                    @foreach ($notes as $note)
                        <li class="flex gap-2.5"><span class="mt-[7px] size-2 flex-none rounded-full bg-danger" aria-hidden="true"></span><span>{{ $note }}</span></li>
                    @endforeach
                </ul>
                <a class="text-sm font-semibold underline" href="{{ route('rules.show') }}">Spielregeln nachlesen</a>
            </section>
        @endif

        <section class="list" aria-label="Zusammensetzung">
            @forelse ($account->byKind() as $kind => $minutes)
                <div class="row">
                    <span class="text-[15px] font-semibold">{{ Entry::KINDS[$kind] }}</span>
                    <span class="ml-auto text-[15px] tabular-nums">{{ $h($minutes) }}</span>
                </div>
            @empty
                <p class="py-4 text-[15px] text-muted">Für {{ $account->year }} ist noch nichts gebucht.</p>
            @endforelse
        </section>

        <section class="card flex flex-col gap-3.5" aria-label="Urlaub und freie Tage">
            @foreach ([
                ['Urlaub', $account->vacationUsed(), $rules->int('vacation_shifts'), 'Schichten', 'urlaub'],
                ['BU-Tage', $account->buDaysUsed(), $rules->int('bu_days'), 'Tage', 'bu'],
                ['Sperrtage', $account->lockDaysUsed(), $rules->int('lock_days'), 'Tage', 'sperrtage'],
            ] as [$label, $used, $max, $unit, $anchor])
                <a href="{{ route('rules.show') }}#{{ $anchor }}" class="flex flex-col gap-1.5">
                    <span class="flex items-baseline justify-between text-[15px]">
                        <span class="font-semibold">{{ $label }}</span>
                        <span class="tabular-nums {{ $used > $max ? 'font-bold text-danger' : 'text-muted' }}">{{ $used }} von {{ $max }} {{ $unit }}</span>
                    </span>
                    <span class="flex h-2 rounded bg-soft" aria-hidden="true">
                        <span class="rounded {{ $used > $max ? 'bg-danger' : 'bg-brand' }}" style="width: {{ $max > 0 ? min(100, round($used / $max * 100)) : 0 }}%"></span>
                    </span>
                </a>
            @endforeach
            <p class="text-sm text-muted">Gezählt wird, was für {{ $account->year }} eingetragen ist, auch wenn es noch bevorsteht.</p>
        </section>

        <h2 class="mx-1 mt-1">Jahresende, wenn alles so kommt</h2>
        <section class="list">
            <div class="row">
                <span class="text-[15px] font-semibold">Jahreskonto gegen Soll</span>
                <span class="ml-auto text-[15px] tabular-nums">{{ $remaining > 0 ? '−' : '+' }}{{ $h(abs($remaining)) }}</span>
            </div>
            <div class="row">
                <span class="text-[15px] font-semibold">Freiwilligendienst-Konto</span>
                <span class="ml-auto text-[15px] tabular-nums">+{{ $h($voluntary) }}</span>
            </div>
            <div class="row">
                <span class="text-[15px] font-bold">Saldo</span>
                <span class="ml-auto text-[15px] font-bold tabular-nums {{ $balance < 0 ? 'text-danger' : '' }}">{{ $balance < 0 ? '−' : '+' }}{{ $h(abs($balance)) }}</span>
            </div>
            @if ($balance > 0)
                <div class="row">
                    <span class="text-[15px] font-semibold">Davon ins Überstundenkonto</span>
                    <span class="ml-auto text-[15px] tabular-nums">{{ $h($account->overtimeTransfer()) }}</span>
                </div>
            @endif
        </section>
        <p class="mx-1 text-sm text-muted">
            @if ($balance < 0)
                Ein Minus bis {{ $rules->int('carry_over_shifts') }} Schichten kannst du auf Wunsch ins Folgejahr mitnehmen und bis 31. März ausgleichen. Den Wunsch meldest du bis 30. November.
            @else
                Ein Plus geht zu {{ $rules->text('overtime_transfer_percent') }} Prozent ins Überstundenkonto.
            @endif
            <a class="font-semibold underline" href="{{ route('rules.show') }}#jahresende">So läuft die Saldierung</a>
        </p>

        <h2 class="mx-1 mt-1">Monate</h2>
        <section class="list">
            @foreach ($account->months() as $month => $data)
                <a href="{{ route('shifts.index', ['monat' => sprintf('%d-%02d', $account->year, $month)]) }}" class="row">
                    <span class="w-24 text-[15px] font-semibold">{{ CarbonImmutable::create($account->year, $month, 1)->isoFormat('MMMM') }}</span>
                    <span class="text-[15px] tabular-nums {{ $data['flag'] ? 'font-bold text-danger' : 'text-muted' }}">
                        {{ $data['shifts'] }} {{ $data['shifts'] === 1 ? 'Schicht' : 'Schichten' }}@if ($data['flag'] === 'under'), unter {{ $rules->int('month_min_shifts') }}@elseif ($data['flag']), über {{ $rules->int('month_max_shifts') }}@endif
                    </span>
                    <span class="ml-auto text-[15px] tabular-nums">{{ $h($data['minutes']) }}</span>
                </a>
            @endforeach
        </section>
        <p class="mx-1 text-sm text-muted">Als Schicht zählen Dienste ab {{ $rules->text('day_duty_hours') }} Stunden sowie Urlaubs-, Krankheits- und Lehrgangstage. Geplant sind {{ $rules->int('month_min_shifts') }} bis {{ $rules->int('month_max_shifts') }} im Monat.</p>

        <h2 class="mx-1 mt-1">Feiertage {{ $account->year }}</h2>
        <section class="list">
            @foreach ($account->holidays as $holiday)
                <div class="row">
                    <span class="flex min-w-0 flex-col gap-px">
                        <span class="truncate text-[15px] font-semibold">{{ $holiday->name }}</span>
                        <span class="text-sm text-muted">{{ $holiday->date->isoFormat('dd, D. MMMM') }}</span>
                    </span>
                    <span class="ml-auto text-[15px] whitespace-nowrap tabular-nums {{ $holiday->credited ? '' : 'text-muted' }}">
                        {{ $holiday->credited ? $h($rules->minutes('holiday_credit_hours')) : 'zählt nicht' }}
                    </span>
                </div>
            @endforeach
        </section>
        @if ($rules->state() === null)
            <p class="mx-1 text-sm text-muted">Es sind nur die bundesweiten Feiertage berücksichtigt. <a class="font-semibold underline" href="{{ route('rules.edit') }}#feiertage">Bundesland einstellen</a></p>
        @endif

        <section class="list">
            <a href="{{ route('timesheets.index') }}" class="row">
                <span class="text-[15px] font-semibold">Zeitnachweise</span>
                <span class="ml-auto text-[15px] text-muted">prüfen und übernehmen</span>
                @include('partials.chevron')
            </a>
            <a href="{{ route('review.index', ['jahr' => $account->year]) }}" class="row">
                <span class="text-[15px] font-semibold">Rückblick</span>
                <span class="ml-auto text-[15px] text-muted">Einsätze auswerten</span>
                @include('partials.chevron')
            </a>
            <a href="{{ route('commute.index', ['jahr' => $account->year]) }}" class="row">
                <span class="text-[15px] font-semibold">Arbeitsfahrten</span>
                <span class="ml-auto text-[15px] text-muted">für die Steuererklärung</span>
                @include('partials.chevron')
            </a>
            <a href="{{ route('rules.show') }}" class="row">
                <span class="text-[15px] font-semibold">Spielregeln</span>
                <span class="ml-auto text-[15px] text-muted">So wird gerechnet</span>
                @include('partials.chevron')
            </a>
        </section>
    </main>
@endsection
