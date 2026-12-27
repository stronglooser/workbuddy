<div class="flex flex-col gap-4">
    @if ($summary)
        <section class="card flex flex-col gap-2">
            <h2 class="text-lg">Vorschau</h2>
            <p class="text-[15px] text-muted">Wähle je Titel, was daraus wird. Einzelne Termine kannst du darunter anders zuordnen oder auslassen. Gespeichert wird erst mit „Übernehmen“.</p>
        </section>

        @foreach ($groups as $group)
            @php
                $first = $group['events'][0];
                $last = $group['events'][count($group['events']) - 1];
                $assigned = ($mapping[$group['key']] ?? '') !== '';
                $touched = $assigned || collect($group['events'])->contains(fn ($e) => $plan[$e->key()]['target'] !== null);
            @endphp
            <section class="card flex flex-col gap-3" wire:key="group-{{ $group['key'] }}">
                <div class="flex flex-col gap-px">
                    <h3 class="flex items-center gap-2 break-words">
                        @if ($group['color'])
                            {{-- Farbe des Symbols aus der Datei, keine Farbe des Designs. --}}
                            <span class="size-4 flex-none rounded-full border border-line" style="background: {{ $group['color'] }}" aria-hidden="true"></span>
                        @endif
                        {{ $group['title'] }}
                    </h3>
                    <span class="text-sm text-muted">
                        {{ count($group['events']) === 1 ? '1 Termin' : count($group['events']).' Termine' }}
                        · {{ $first->firstDay()->isoFormat('D.M.YYYY') }}@if (! $first->firstDay()->equalTo($last->firstDay())) bis {{ $last->firstDay()->isoFormat('D.M.YYYY') }}@endif
                        · {{ $first->timeLabel() }}
                    </span>
                </div>
                <div>
                    <label class="label" for="map-{{ $group['key'] }}">Übernehmen als</label>
                    <select class="field" id="map-{{ $group['key'] }}" wire:model.live="mapping.{{ $group['key'] }}">
                        <option value="">Nicht übernehmen</option>
                        <optgroup label="Dienst">
                            @foreach ($targets['types'] as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </optgroup>
                        <optgroup label="Abwesenheit">
                            @foreach ($targets['absences'] as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </optgroup>
                    </select>
                </div>
                <details wire:ignore.self>
                    <summary class="cursor-pointer text-sm font-semibold">Einzelne Termine</summary>
                    <div class="mt-2 flex flex-col">
                        @foreach ($group['events'] as $event)
                            @php $state = $plan[$event->key()]; @endphp
                            <div class="row flex-wrap" wire:key="event-{{ $event->key() }}">
                                <span class="flex min-w-0 flex-col gap-px">
                                    <span class="text-[15px] font-semibold">
                                        {{ $event->firstDay()->isoFormat('dd, D.M.YYYY') }}@if (! $event->firstDay()->equalTo($event->lastDay())) bis {{ $event->lastDay()->isoFormat('D.M.') }}@endif
                                    </span>
                                    <span class="text-sm text-muted">
                                        {{ $event->timeLabel() }}@if ($event->recurring) · Serientermin, nur der erste Tag @endif
                                        @if ($state['exists']) · schon vorhanden @endif
                                    </span>
                                </span>
                                <select class="field ml-auto h-11! w-44! text-sm!" aria-label="Zuordnung für {{ $event->firstDay()->isoFormat('D.M.YYYY') }}" wire:model.live="overrides.{{ $event->key() }}">
                                    <option value="">Wie oben</option>
                                    <option value="skip">Auslassen</option>
                                    <optgroup label="Dienst">
                                        @foreach ($targets['types'] as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </optgroup>
                                    <optgroup label="Abwesenheit">
                                        @foreach ($targets['absences'] as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </optgroup>
                                </select>
                            </div>
                        @endforeach
                    </div>
                </details>
            </section>
        @endforeach

        <section class="card flex flex-col gap-3">
            <p class="text-[15px]" aria-live="polite">
                <strong>{{ $summary['shifts'] === 1 ? '1 Dienst' : $summary['shifts'].' Dienste' }}</strong> und
                <strong>{{ $summary['absences'] === 1 ? '1 Abwesenheit' : $summary['absences'].' Abwesenheiten' }}</strong> werden übernommen.
                @if ($summary['existing'] > 0)
                    {{ $summary['existing'] === 1 ? '1 Termin ist' : $summary['existing'].' Termine sind' }} schon vorhanden und {{ $summary['existing'] === 1 ? 'wird' : 'werden' }} nicht doppelt angelegt.
                @endif
            </p>
            <button class="btn" type="button" wire:click="import" wire:loading.attr="disabled" @disabled($summary['shifts'] + $summary['absences'] === 0)>Übernehmen</button>
        </section>
    @endif
</div>
