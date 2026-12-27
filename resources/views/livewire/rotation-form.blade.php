<form wire:submit="save" class="card flex flex-col gap-3.5">
    <h2 class="text-lg">{{ $ruleId ? 'Regel ändern' : 'Neue Regel' }}</h2>

    <div>
        <label class="label" for="rule-name">Name</label>
        <input class="field" id="rule-name" type="text" maxlength="60" wire:model="name" required>
        @error('name') <p class="error">{{ $message }}</p> @enderror
    </div>

    <div>
        <label class="label" for="rule-purpose">Aufgabe</label>
        <select class="field" id="rule-purpose" wire:model.live="purpose">
            @foreach (\App\Models\RotationRule::PURPOSES as $key => $label)
                <option value="{{ $key }}">{{ $label }}</option>
            @endforeach
        </select>
        <p class="mt-1.5 text-sm text-muted">
            @if ($purpose === 'plan')
                Der Jahresplan erscheint nicht im Kalender. Nach ihm zählt die App die Schichten bei Urlaub und Krankheit.
            @else
                Diese Tage zeigt der Kalender als mögliche Dienste. Ohne eigenen Jahresplan zählen sie auch bei Urlaub und Krankheit.
            @endif
        </p>
        @error('purpose') <p class="error">{{ $message }}</p> @enderror
    </div>

    <div class="grid grid-cols-2 gap-3">
        <div>
            <label class="label" for="rule-from">Gültig ab</label>
            <input class="field" id="rule-from" type="date" wire:model="validFrom" required>
            @error('validFrom') <p class="error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="label" for="rule-until">Gültig bis <span class="font-normal text-muted">(freiwillig)</span></label>
            <input class="field" id="rule-until" type="date" wire:model="validUntil">
            @error('validUntil') <p class="error">{{ $message }}</p> @enderror
        </div>
    </div>

    <div>
        <label class="label" for="rule-reference">Erster Tag des Musters</label>
        <input class="field" id="rule-reference" type="date" wire:model.live="referenceDate" required>
        <p class="mt-1.5 text-sm text-muted">An diesem Tag beginnt das Muster mit Tag 1. Ein bekannter Diensttag genügt.</p>
        @error('referenceDate') <p class="error">{{ $message }}</p> @enderror
    </div>

    <div>
        <label class="label" for="rule-verified">Mit dem Jahresplan abgeglichen bis <span class="font-normal text-muted">(freiwillig)</span></label>
        <input class="field" id="rule-verified" type="date" wire:model="verifiedUntil">
        <p class="mt-1.5 text-sm text-muted">Der Jahresplan weicht an einzelnen Tagen vom Muster ab. Solche Tage änderst du im Kalender. Alles nach diesem Datum zeigt die App als vorläufig.</p>
        @error('verifiedUntil') <p class="error">{{ $message }}</p> @enderror
    </div>

    <fieldset class="flex flex-col gap-2">
        <legend class="label">Muster, das sich wiederholt</legend>
        @foreach ($pattern as $index => $value)
            <div class="flex items-center gap-3" wire:key="pattern-{{ $index }}">
                <label class="w-14 flex-none text-sm font-semibold text-muted" for="pattern-{{ $index }}">Tag {{ $index + 1 }}</label>
                <select class="field" id="pattern-{{ $index }}" wire:model.live="pattern.{{ $index }}">
                    <option value="">frei</option>
                    @foreach ($types as $type)
                        <option value="{{ $type->id }}">{{ $type->name }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach
        @error('pattern') <p class="error">{{ $message }}</p> @enderror
        @error('pattern.*') <p class="error">{{ $message }}</p> @enderror
        <div class="mt-1 flex gap-2">
            <button type="button" class="btn-quiet" wire:click="addDay">Tag hinzufügen</button>
            @if (count($pattern) > 1)
                <button type="button" class="btn-quiet" wire:click="removeDay">Tag entfernen</button>
            @endif
        </div>
    </fieldset>

    <label class="flex items-start gap-3 text-[15px] font-semibold">
        <input class="mt-0.5 size-5 flex-none accent-[var(--wb-fg)]" type="checkbox" wire:model="confirmRequired">
        <span>Rhythmustage sind nur mögliche Dienste
            <span class="block text-sm font-normal text-muted">Der Kalender zeigt sie als Ring. Ein Dienst zählt erst, wenn du ihn bestätigst. Ohne Haken gilt jeder Rhythmustag als Dienst.</span>
        </span>
    </label>

    @if ($preview)
        <div>
            <p class="label">Vorschau der ersten 14 Tage</p>
            <div class="grid grid-cols-7 gap-y-2">
                @foreach ($preview as $day)
                    <span class="flex flex-col items-center gap-1">
                        <span class="text-[11px] text-muted">{{ $day['date']->isoFormat('dd D.') }}</span>
                        <span class="day size-9! text-xs! {{ $day['short'] ? 'day-shift' : 'border border-line' }}">{{ $day['short'] ?? '' }}</span>
                    </span>
                @endforeach
            </div>
        </div>
    @endif

    <div class="flex gap-2">
        <button type="submit" class="btn flex-1">Regel speichern</button>
        @if ($ruleId)
            <a class="btn-quiet h-12!" href="{{ route('rotation.index') }}">Abbrechen</a>
        @endif
    </div>
</form>
