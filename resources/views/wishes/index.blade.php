@extends('layouts.app')

@section('title', 'Freiwünsche')

@php
    use App\Models\Absence;
    use App\Models\FreeWish;
    use Carbon\CarbonImmutable;

    $first = $month->first;
    $key = $first->format('Y-m');
    $left = $month->daysLeft();
    $deadline = $month->deadline();
    $plural = fn (int $count, string $one, string $many) => $count.' '.($count === 1 ? $one : $many);
    $rate = fn (array $row) => $row['rate'] === null ? '–' : $row['rate'].' %';
    $planned = $month->count(Absence::STATUS_PLANNED);
    $blocked = count($month->blockedByBu);
    $weekendOpen = $month->openWeekendShifts();
@endphp

@section('content')
    <header class="mb-[18px] flex items-center gap-2">
        <div class="mr-auto flex flex-col gap-1">
            <h1>Freiwünsche</h1>
            <p class="text-[15px] text-muted">{{ $first->isoFormat('MMMM YYYY') }}</p>
        </div>
        <a href="{{ route('wishes.index', ['monat' => $first->subMonth()->format('Y-m')]) }}" class="icon-btn" aria-label="Vorheriger Monat">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5 L8 12 L15 19"/></svg>
        </a>
        <a href="{{ route('wishes.index', ['monat' => $first->addMonth()->format('Y-m')]) }}" class="icon-btn" aria-label="Nächster Monat">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5 L16 12 L9 19"/></svg>
        </a>
    </header>

    <main class="flex flex-col gap-4">
        <section class="flex flex-col gap-4 overflow-hidden rounded-3xl bg-brand p-5 text-on-brand">
            <div class="flex flex-col gap-1">
                <span class="text-sm font-semibold">Abgabe für {{ $first->isoFormat('MMMM') }}</span>
                <span class="text-[32px] leading-none font-extrabold tracking-tight">bis {{ $deadline->isoFormat('dd, D. MMMM') }}</span>
                <span class="font-medium">
                    @if ($left > 1) noch {{ $left }} Tage
                    @elseif ($left === 1) noch bis morgen
                    @elseif ($left === 0) heute ist der letzte Tag
                    @else die Frist ist vorbei
                    @endif
                </span>
            </div>
            <dl class="grid grid-cols-2 gap-4 text-sm">
                @foreach (FreeWish::KINDS as $kind => $label)
                    <div class="flex flex-col gap-0.5">
                        <dt class="font-semibold">{{ $label }}</dt>
                        <dd class="text-2xl leading-none font-extrabold tabular-nums">{{ $month->used($kind) }} <span class="text-base font-semibold">von {{ $month->limit($kind) }}</span></dd>
                    </div>
                @endforeach
            </dl>
        </section>

        @if (! $first->equalTo($planning))
            <a class="btn-quiet self-start" href="{{ route('wishes.index') }}">Zum Planungsmonat {{ $planning->isoFormat('MMMM') }}</a>
        @endif

        @if ($blocked > 0 || $weekendOpen > 0 || $month->used('fw1') > $month->limit('fw1') || $month->used('fw2') > $month->limit('fw2'))
            <section class="card flex flex-col gap-2">
                <h2 class="text-lg">Das fällt auf</h2>
                <ul class="flex flex-col gap-2 text-[15px]">
                    @if ($blocked > 0)
                        <li>{{ $blocked === 1 ? 'Eine Planschicht fällt' : $blocked.' Planschichten fallen' }} auf BU-Tage. Das ist mit {{ $plural($blocked, 'Freiwunsch 1', 'Freiwünschen 1') }} verrechnet.</li>
                    @endif
                    @foreach (FreeWish::KINDS as $kind => $label)
                        @if ($month->used($kind) > $month->limit($kind))
                            <li>{{ $label }}: {{ $month->used($kind) }} eingetragen, möglich {{ $kind === 'fw2' ? 'sind im Schnitt' : 'sind' }} {{ $month->limit($kind) }}.</li>
                        @endif
                    @endforeach
                    @if ($weekendOpen > 0)
                        <li>{{ $weekendOpen === 1 ? 'Ein möglicher Diensttag' : $weekendOpen.' mögliche Diensttage' }} am Wochenende ohne Wunsch. Ein freies Wochenende musst du als Freiwunsch abgeben, sonst gilt: kein Wunsch.</li>
                    @endif
                </ul>
            </section>
        @endif

        <h2 class="mx-1 mt-1">Mögliche Diensttage</h2>
        <section class="list px-4!">
            @forelse ($month->days as $day)
                @php $wish = $day['wish']; $date = $day['date']; @endphp
                <div class="row flex-wrap" id="tag-{{ $date->format('Y-m-d') }}">
                    <span class="flex size-11 flex-none flex-col items-center justify-center rounded-[14px] {{ $day['plan'] ? 'bg-brand text-on-brand' : 'border border-line' }}">
                        <span class="text-[11px] leading-tight font-semibold">{{ $date->isoFormat('dd') }}</span>
                        <span class="text-base leading-tight font-extrabold">{{ $date->day }}</span>
                    </span>
                    <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                        <span class="text-[15px] font-bold">
                            {{ $wish ? $wish->label() : ($day['plan'] ? 'Möglicher Dienst' : 'Kein Diensttag') }}
                        </span>
                        <span class="text-sm text-muted">
                            {{ collect([
                                $wish && ! $day['plan'] ? 'kein Diensttag im Rhythmus' : null,
                                $day['weekend'] ? 'Wochenende' : null,
                                $day['holiday']?->name,
                                $day['absence']?->label(),
                                $wish?->note,
                            ])->filter()->implode(' · ') ?: $date->isoFormat('dddd') }}
                        </span>
                    </span>
                    @if ($wish)
                        @include('partials.status-chip', ['status' => $wish->status, 'label' => $wish->statusLabel()])
                        <span class="flex w-full flex-wrap items-center gap-2">
                            <form method="POST" action="{{ route('wishes.update', $wish->id) }}" class="flex-1">
                                @csrf @method('PUT')
                                <label class="sr-only" for="status-{{ $wish->id }}">Stand</label>
                                <select class="field h-10! text-sm!" id="status-{{ $wish->id }}" name="status" onchange="this.form.submit()">
                                    @foreach (Absence::STATUSES as $status => $label)
                                        <option value="{{ $status }}" @selected($wish->status === $status)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <noscript><button class="btn-quiet mt-2" type="submit">Stand speichern</button></noscript>
                            </form>
                            <form method="POST" action="{{ route('wishes.store') }}">
                                @csrf
                                <input type="hidden" name="date" value="{{ $date->format('Y-m-d') }}">
                                <input type="hidden" name="kind" value="{{ $wish->kind === 'fw1' ? 'fw2' : 'fw1' }}">
                                <button class="btn-quiet" type="submit">Zu {{ $wish->kind === 'fw1' ? 'FW 2' : 'FW 1' }}</button>
                            </form>
                            <form method="POST" action="{{ route('wishes.destroy', $wish->id) }}">
                                @csrf @method('DELETE')
                                <button class="btn-danger" type="submit">Löschen</button>
                            </form>
                        </span>
                    @elseif (! $day['absence'])
                        <form method="POST" action="{{ route('wishes.store') }}" class="flex gap-2">
                            @csrf
                            <input type="hidden" name="date" value="{{ $date->format('Y-m-d') }}">
                            <button class="btn-quiet" type="submit" name="kind" value="fw1" aria-label="Freiwunsch 1 am {{ $date->isoFormat('D. MMMM') }}">FW 1</button>
                            <button class="btn-quiet" type="submit" name="kind" value="fw2" aria-label="Freiwunsch 2 am {{ $date->isoFormat('D. MMMM') }}">FW 2</button>
                        </form>
                    @endif
                </div>
            @empty
                <p class="py-4 text-[15px] text-muted">Für diesen Monat gibt es noch keinen Dienstrhythmus. <a class="font-semibold underline" href="{{ route('rotation.index') }}">Rotationsregel öffnen</a></p>
            @endforelse
        </section>

        @if ($planned > 0)
            <form method="POST" action="{{ route('wishes.submit') }}">
                @csrf
                <input type="hidden" name="month" value="{{ $key }}">
                <button class="btn w-full" type="submit">{{ $planned === 1 ? 'Wunsch' : $planned.' Wünsche' }} als eingereicht markieren</button>
            </form>
            <p class="mx-1 text-sm text-muted">Die App reicht nichts ein. Abgeben musst du die Wünsche selbst, per Formular oder E-Mail an die Dienstplaner. Mündliche Wünsche zählen nicht.</p>
        @endif

        <form method="POST" action="{{ route('wishes.store') }}" class="card flex flex-col gap-3.5">
            @csrf
            <h2 class="text-lg">Anderen Tag wünschen</h2>
            <p class="text-[15px] text-muted">Auch für einen Tag außerhalb deines Dienstrhythmus kannst du einen Wunsch eintragen, etwa wenn dort ein Tausch oder Zusatzdienst droht.</p>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="label" for="date">Tag</label>
                    <input class="field" id="date" name="date" type="date" required value="{{ old('date') }}" min="{{ $first->format('Y-m-d') }}" max="{{ $first->endOfMonth()->format('Y-m-d') }}">
                    @error('date') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="kind">Art</label>
                    <select class="field" id="kind" name="kind">
                        @foreach (FreeWish::KINDS as $kind => $label)
                            <option value="{{ $kind }}" @selected(old('kind') === $kind)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="label" for="note">Notiz <span class="font-normal text-muted">(freiwillig)</span></label>
                <input class="field" id="note" name="note" type="text" maxlength="500" value="{{ old('note') }}">
                @error('note') <p class="error">{{ $message }}</p> @enderror
            </div>
            <button class="btn" type="submit">Wunsch eintragen</button>
        </form>

        <section class="card flex flex-col gap-3" id="auswertung">
            <h2 class="text-lg">Auswertung {{ $stats->year }}</h2>
            @if ($stats->total() === 0)
                <p class="text-[15px] text-muted">Noch keine Wünsche für {{ $stats->year }}. Sobald du Wünsche als genehmigt oder abgelehnt markierst, siehst du hier deine Quote.</p>
            @else
                @php $all = $stats->summary(); $weekends = $stats->weekends(); @endphp
                <dl class="grid grid-cols-3 gap-2 text-sm">
                    <div class="flex flex-col"><dt class="text-muted">Genehmigt</dt><dd class="text-2xl font-extrabold tabular-nums">{{ $all['approved'] }}</dd></div>
                    <div class="flex flex-col"><dt class="text-muted">Abgelehnt</dt><dd class="text-2xl font-extrabold tabular-nums">{{ $all['rejected'] }}</dd></div>
                    <div class="flex flex-col"><dt class="text-muted">Quote</dt><dd class="text-2xl font-extrabold tabular-nums">{{ $rate($all) }}</dd></div>
                </dl>
                @if ($all['approved'] + $all['rejected'] > 0)
                    <div class="flex h-2 overflow-hidden rounded-full bg-soft" role="img" aria-label="{{ $all['approved'] }} genehmigt, {{ $all['rejected'] }} abgelehnt">
                        <span class="bg-ok" style="width: {{ $all['rate'] }}%"></span>
                        <span class="bg-danger" style="width: {{ 100 - $all['rate'] }}%"></span>
                    </div>
                @endif
                <p class="text-sm text-muted">Die Quote zählt nur entschiedene Wünsche. Noch offen: {{ $all['open'] }}.</p>

                @php
                    $tables = [
                        'Nach Art' => $stats->byKind(),
                        'Nach Wochentag' => $stats->byWeekday() + ['Wochenende' => $weekends],
                        'Nach Monat' => collect($stats->byMonth())->mapWithKeys(fn ($row, $m) => [CarbonImmutable::create($stats->year, $m, 1)->isoFormat('MMMM') => $row])->all(),
                    ];
                @endphp
                @foreach ($tables as $title => $rows)
                    <table class="w-full text-[15px] tabular-nums">
                        <thead class="text-left text-sm text-muted">
                            <tr><th class="pb-1.5 font-normal">{{ $title }}</th><th class="pb-1.5 text-right font-normal">Ja</th><th class="pb-1.5 text-right font-normal">Nein</th><th class="pb-1.5 text-right font-normal">Offen</th><th class="pb-1.5 text-right font-normal">Quote</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $name => $row)
                                @continue($row['total'] === 0)
                                <tr class="border-t border-line">
                                    <td class="py-2 font-semibold">{{ $name }}</td>
                                    <td class="py-2 text-right">{{ $row['approved'] }}</td>
                                    <td class="py-2 text-right">{{ $row['rejected'] }}</td>
                                    <td class="py-2 text-right">{{ $row['open'] }}</td>
                                    <td class="py-2 text-right">{{ $rate($row) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endforeach
            @endif
        </section>

        <section class="list">
            <a href="{{ route('vacation.index') }}" class="row">
                <span class="text-[15px] font-semibold">Urlaubsplaner</span>
                <span class="ml-auto text-[15px] text-muted">Urlaub und BU-Tage</span>
                @include('partials.chevron')
            </a>
            <a href="{{ route('rules.show') }}#sperrtage" class="row">
                <span class="text-[15px] font-semibold">Regeln zu Freiwünschen</span>
                @include('partials.chevron')
            </a>
        </section>
    </main>
@endsection
