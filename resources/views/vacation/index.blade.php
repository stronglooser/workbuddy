@extends('layouts.app')

@section('title', 'Urlaubsplaner')

@php
    use Carbon\CarbonImmutable;

    $d = fn (CarbonImmutable $date) => $date->isoFormat('dd, D.M.');
    $plural = fn (int $count, string $one, string $many) => $count.' '.($count === 1 ? $one : $many);

    $vacationTotal = $rules->int('vacation_shifts');
    $vacationUsed = $account->vacationUsed();
    $buTotal = $rules->int('bu_days');
    $buUsed = $account->buDaysUsed();
    $share = fn (int $used, int $total) => $total > 0 ? max(0, min(100, round($used / $total * 100))) : 0;
    $minShifts = max(1, $rules->int('vacation_block_min_shifts'));
@endphp

@section('content')
    <header class="mb-[18px] flex items-center gap-2">
        <div class="mr-auto flex flex-col gap-1">
            <h1>Urlaubsplaner</h1>
            <p class="text-[15px] text-muted">Urlaub und BU-Tage {{ $year }}</p>
        </div>
        <a href="{{ route('vacation.index', ['jahr' => $year - 1]) }}" class="icon-btn" aria-label="Jahr {{ $year - 1 }}">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5 L8 12 L15 19"/></svg>
        </a>
        <a href="{{ route('vacation.index', ['jahr' => $year + 1]) }}" class="icon-btn" aria-label="Jahr {{ $year + 1 }}">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5 L16 12 L9 19"/></svg>
        </a>
    </header>

    <main class="flex flex-col gap-4">
        <section class="flex flex-col gap-4 overflow-hidden rounded-3xl bg-brand p-5 text-on-brand">
            <div class="grid grid-cols-2 gap-4">
                <div class="flex flex-col gap-1.5">
                    <span class="text-sm font-semibold">Urlaubsschichten</span>
                    <span class="text-[32px] leading-none font-extrabold tracking-tight tabular-nums">{{ $vacationUsed }} <span class="text-base font-semibold">von {{ $vacationTotal }}</span></span>
                    <div class="flex h-1.5 rounded-full bg-on-brand/25" aria-hidden="true"><span class="rounded-full bg-brand-hi" style="width: {{ $share($vacationUsed, $vacationTotal) }}%"></span></div>
                </div>
                <div class="flex flex-col gap-1.5">
                    <span class="text-sm font-semibold">BU-Tage</span>
                    <span class="text-[32px] leading-none font-extrabold tracking-tight tabular-nums">{{ $buUsed }} <span class="text-base font-semibold">von {{ $buTotal }}</span></span>
                    <div class="flex h-1.5 rounded-full bg-on-brand/25" aria-hidden="true"><span class="rounded-full bg-brand-hi" style="width: {{ $share($buUsed, $buTotal) }}%"></span></div>
                </div>
            </div>
            <span class="text-sm font-medium">Gezählt wird alles, was geplant, eingereicht oder genehmigt ist.</span>
        </section>

        @if (! $hasPlan)
            <p class="card text-[15px]">Für {{ $year }} gibt es noch keinen Jahresplan. Der Planer braucht deine Rotationsregel für dieses Jahr. <a class="font-semibold underline" href="{{ route('rotation.index') }}">Rotationsregel öffnen</a></p>
        @elseif ($provisional)
            <p class="mx-1 text-sm text-muted">Vorläufig: Der Jahresplan {{ $year }} ist nur aus dem Muster gerechnet und noch nicht mit dem echten Plan abgeglichen. Prüfe die Vorschläge, sobald der Plan vorliegt. <a class="font-semibold underline" href="{{ route('rotation.index') }}">Stand ändern</a></p>
        @endif

        @if ($hints !== [])
            <section class="card flex flex-col gap-2">
                <h2 class="text-lg">Das fällt auf</h2>
                <ul class="flex flex-col gap-2 text-[15px]">
                    @foreach ($hints as $hint)
                        <li class="flex gap-2.5"><span class="mt-[9px] size-1.5 flex-none rounded-full bg-danger" aria-hidden="true"></span><span>{{ $hint }}</span></li>
                    @endforeach
                </ul>
            </section>
        @endif

        <h2 class="mx-1 mt-1">Deine Blöcke {{ $year }}</h2>
        <section class="list">
            @forelse ($blocks as $block)
                <div class="row flex-wrap">
                    <span class="flex min-w-0 flex-1 flex-col gap-1">
                        <span class="flex flex-wrap items-center gap-2">
                            <span class="text-[15px] font-bold">{{ $d($block['absence']->starts_on) }} – {{ $d($block['absence']->ends_on) }}</span>
                            @include('partials.status-chip', ['status' => $block['absence']->status, 'label' => $block['absence']->statusLabel()])
                        </span>
                        <span class="text-sm text-muted">
                            {{ $plural($block['shifts'], 'Schicht', 'Schichten') }} · {{ $plural($block['days'], 'Urlaubstag', 'Urlaubstage') }}@if ($block['bu'] > 0) · {{ $plural($block['bu'], 'BU-Tag', 'BU-Tage') }}@endif
                            · {{ $block['freeDays'] }} Tage frei am Stück ({{ $block['freeFrom']->isoFormat('D.M.') }} – {{ $block['freeTo']->isoFormat('D.M.') }})
                        </span>
                        @foreach ($block['hints'] as $hint)
                            <span class="text-sm font-semibold">{{ $hint }}</span>
                        @endforeach
                    </span>
                    <a class="btn-quiet" href="{{ route('absences.index', ['bearbeiten' => $block['absence']->id]) }}#formular">Ändern</a>
                </div>
            @empty
                <p class="py-4 text-[15px] text-muted">Noch kein Urlaub für {{ $year }} eingetragen. Such dir unten ein Fenster aus.</p>
            @endforelse
        </section>

        @if ($hasPlan)
            <form method="GET" action="{{ route('vacation.index') }}#vorschlaege" class="card flex flex-col gap-3.5">
                <input type="hidden" name="jahr" value="{{ $year }}">
                <h2 class="text-lg">Zeitraum frei bekommen</h2>
                <p class="text-[15px] text-muted">Du gibst an, wann du weg sein willst. Der Planer zeigt, womit das am wenigsten kostet.</p>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label" for="von">Frei von</label>
                        <input class="field" id="von" name="von" type="date" required value="{{ $search['von'] ?? '' }}">
                    </div>
                    <div>
                        <label class="label" for="bis">Frei bis</label>
                        <input class="field" id="bis" name="bis" type="date" required value="{{ $search['bis'] ?? '' }}">
                    </div>
                </div>
                @error('bis') <p class="error">{{ $message }}</p> @enderror
                <label class="flex items-center gap-3 text-[15px] font-semibold">
                    <input class="size-5 accent-[var(--wb-fg)]" type="checkbox" name="ohne_bu" value="1" @checked(! $withBu)>
                    Ohne BU-Tage rechnen
                </label>
                <button class="btn" type="submit">Wege zeigen</button>
            </form>

            <form method="GET" action="{{ route('vacation.index') }}#vorschlaege" class="card flex flex-col gap-3.5">
                <input type="hidden" name="jahr" value="{{ $year }}">
                <h2 class="text-lg">Beste Fenster im Monat</h2>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label" for="monat">Monat</label>
                        <select class="field" id="monat" name="monat">
                            @for ($m = 1; $m <= 12; $m++)
                                <option value="{{ $m }}" @selected((int) ($search['monat'] ?? 0) === $m)>{{ CarbonImmutable::create($year, $m, 1)->isoFormat('MMMM') }}</option>
                            @endfor
                        </select>
                    </div>
                    <div>
                        <label class="label" for="schichten">Urlaubsschichten</label>
                        <select class="field" id="schichten" name="schichten">
                            @for ($s = $minShifts; $s <= max($minShifts, $vacationTotal); $s++)
                                <option value="{{ $s }}" @selected((int) ($search['schichten'] ?? 0) === $s)>{{ $s }}</option>
                            @endfor
                        </select>
                    </div>
                </div>
                <label class="flex items-center gap-3 text-[15px] font-semibold">
                    <input class="size-5 accent-[var(--wb-fg)]" type="checkbox" name="ohne_bu" value="1" @checked(! $withBu)>
                    Ohne BU-Tage rechnen
                </label>
                <button class="btn" type="submit">Fenster zeigen</button>
            </form>
        @endif

        @if ($results !== null)
            <h2 class="mx-1 mt-1 scroll-mt-4" id="vorschlaege">{{ $heading }}</h2>
            @forelse ($results as $option)
                <section class="card flex flex-col gap-3">
                    <div class="flex flex-col gap-1">
                        <span class="text-sm text-muted">Urlaub beantragen</span>
                        <span class="text-xl font-extrabold tracking-tight">{{ $d($option->from) }} – {{ $d($option->to) }}</span>
                    </div>
                    <dl class="grid grid-cols-3 gap-2 text-sm">
                        <div class="flex flex-col"><dt class="text-muted">Schichten</dt><dd class="text-lg font-extrabold tabular-nums">{{ $option->shiftCount() }}</dd></div>
                        <div class="flex flex-col"><dt class="text-muted">Urlaubstage</dt><dd class="text-lg font-extrabold tabular-nums">{{ $option->vacationDays() }}</dd></div>
                        <div class="flex flex-col"><dt class="text-muted">Frei am Stück</dt><dd class="text-lg font-extrabold tabular-nums">{{ $option->freeDays() }}</dd></div>
                    </dl>
                    <ul class="flex flex-col gap-1.5 text-[15px]">
                        <li>Ohne Dienst vom {{ $d($option->freeFrom) }} bis {{ $d($option->freeTo) }}, darin {{ $plural($option->weekendDays(), 'Wochenendtag', 'Wochenendtage') }}.</li>
                        <li>Urlaubsschichten: {{ collect($option->shifts)->map(fn ($date) => $date->isoFormat('D.M.'))->implode(', ') }}</li>
                        @foreach (['vor' => $option->buBefore, 'nach' => $option->buAfter] as $where => $bu)
                            @continue($bu === null)
                            <li>BU {{ $where }} dem Urlaub: {{ $bu[0]->equalTo($bu[1]) ? $d($bu[0]) : $d($bu[0]).' – '.$d($bu[1]) }}</li>
                        @endforeach
                        @if ($option->dropped !== [])
                            <li class="text-muted">Auf die BU-Tage {{ count($option->dropped) === 1 ? 'fällt eine Planschicht' : 'fallen '.count($option->dropped).' Planschichten' }} ({{ collect($option->dropped)->map(fn ($date) => $date->isoFormat('D.M.'))->implode(', ') }}). Das kostet {{ $plural(count($option->dropped), 'Freiwunsch 1', 'Freiwünsche 1') }}, und die Stunden bringst du an anderen Tagen.</li>
                        @endif
                        @if ($option->shiftCount() > $vacationTotal - $vacationUsed)
                            <li class="font-semibold">Dafür reichen deine restlichen Urlaubsschichten nicht ({{ max(0, $vacationTotal - $vacationUsed) }} übrig).</li>
                        @endif
                        @if ($option->buDays() > $buTotal - $buUsed)
                            <li class="font-semibold">Dafür reichen deine restlichen BU-Tage nicht ({{ max(0, $buTotal - $buUsed) }} übrig).</li>
                        @endif
                    </ul>
                    <form method="POST" action="{{ route('vacation.store') }}">
                        @csrf
                        <input type="hidden" name="first" value="{{ $option->shifts[0]->format('Y-m-d') }}">
                        <input type="hidden" name="shifts" value="{{ $option->shiftCount() }}">
                        <input type="hidden" name="bu_before" value="{{ $option->buDaysBefore() }}">
                        <input type="hidden" name="bu_after" value="{{ $option->buDaysAfter() }}">
                        <button class="btn-quiet h-12! w-full" type="submit">Als geplant eintragen</button>
                    </form>
                </section>
            @empty
                <p class="card text-[15px] text-muted">Dafür findet der Planer keinen Weg. Liegt dort schon ein Urlaub, oder ist der Zeitraum länger als {{ $vacationTotal }} Urlaubsschichten tragen?</p>
            @endforelse
        @endif

        @if ($hasPlan)
            <section class="card flex flex-col gap-3">
                <h2 class="text-lg">Was ein Block bringt</h2>
                <p class="text-[15px] text-muted">Bestes Fenster {{ $year }} je Blockgröße: Tage am Stück ohne Dienst.</p>
                <table class="w-full text-[15px] tabular-nums">
                    <thead class="text-left text-sm text-muted">
                        <tr><th class="pb-1.5 font-normal">Schichten</th><th class="pb-1.5 font-normal">Urlaubstage</th><th class="pb-1.5 font-normal">Frei</th><th class="pb-1.5 font-normal">Mit BU</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($table as $shifts => $row)
                            @continue($row['plain'] === null && $row['bu'] === null)
                            <tr class="border-t border-line">
                                <td class="py-2 font-bold">{{ $shifts }}</td>
                                <td class="py-2">{{ $row['plain']?->vacationDays() ?? '–' }}</td>
                                <td class="py-2">{{ $row['plain']?->freeDays() ?? '–' }}</td>
                                <td class="py-2">@if ($row['bu']) {{ $row['bu']->freeDays() }} <span class="text-sm text-muted">mit {{ $row['bu']->buDays() }} BU</span> @else – @endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="text-sm text-muted">Als Urlaub zählen nur die Schichten deines Jahresplans im beantragten Zeitraum. Der Planer zieht den Zeitraum deshalb über die freien Tage davor und danach. <a class="font-semibold underline" href="{{ route('rules.show') }}#urlaub">Regeln zum Urlaub</a></p>
            </section>
        @endif

        <section class="list">
            <a href="{{ route('absences.index') }}" class="row">
                <span class="text-[15px] font-semibold">Abwesenheiten</span>
                <span class="ml-auto text-[15px] text-muted">Stand ändern, löschen</span>
                @include('partials.chevron')
            </a>
            <a href="{{ route('wishes.index') }}" class="row">
                <span class="text-[15px] font-semibold">Freiwünsche</span>
                <span class="ml-auto text-[15px] text-muted">Monatsplanung</span>
                @include('partials.chevron')
            </a>
        </section>
    </main>
@endsection
