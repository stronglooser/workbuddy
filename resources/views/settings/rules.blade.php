@extends('layouts.app')

@section('title', 'Regelwerte')

@php
    use App\Regulations\Rulebook;
    use App\Schedule\Holidays;

    $groups = collect(Rulebook::FIELDS)->map(fn ($field, $key) => ['key' => $key] + array_combine(['group', 'label', 'unit', 'min', 'max', 'step'], $field))->groupBy('group');
@endphp

@section('content')
    @include('partials.page-header', ['title' => 'Regelwerte', 'back' => route('settings.index'), 'lead' => 'Die Zahlen, mit denen die App rechnet. Vorbelegt nach den Regeln deiner Dienststelle.'])

    <form method="POST" action="{{ route('rules.update') }}" class="flex flex-col gap-4">
        @csrf @method('PUT')

        @foreach ($groups as $group => $fields)
            <section class="card flex flex-col gap-3.5" @if ($group === 'Feiertage') id="feiertage" @endif>
                <h2 class="text-lg">{{ $group }}</h2>

                @if ($group === 'Feiertage')
                    <div>
                        <label class="label" for="state">Bundesland</label>
                        <select class="field" id="state" name="state">
                            <option value="">Nur bundesweite Feiertage</option>
                            @foreach (Holidays::STATES as $code => $name)
                                <option value="{{ $code }}" @selected(old('state', $rules->state()) === $code)>{{ $name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1.5 text-sm text-muted">Feiertage, die nur in einzelnen Gemeinden gelten, fehlen.</p>
                        @error('state') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="label" for="holiday_last_weekday">Gesetzliche Feiertage zählen</label>
                        <select class="field" id="holiday_last_weekday" name="holiday_last_weekday">
                            @foreach (Rulebook::WEEKDAYS as $value => $name)
                                <option value="{{ $value }}" @selected((int) old('holiday_last_weekday', $rules->int('holiday_last_weekday')) === $value)>{{ $name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1.5 text-sm text-muted">Heiligabend, Silvester und Rosenmontag zählen immer.</p>
                    </div>
                @endif

                @foreach ($fields as $field)
                    <div>
                        <label class="label" for="{{ $field['key'] }}">{{ $field['label'] }} <span class="font-normal text-muted">({{ $field['unit'] }})</span></label>
                        <input class="field" id="{{ $field['key'] }}" name="{{ $field['key'] }}" type="text" inputmode="decimal" required
                               value="{{ old($field['key'], $rules->text($field['key'])) }}">
                        @if ($rules->number($field['key']) != $defaults[$field['key']])
                            <p class="mt-1.5 text-sm text-muted">Vorbelegt: {{ rtrim(rtrim(number_format($defaults[$field['key']], 2, ',', '.'), '0'), ',') }}</p>
                        @endif
                        @error($field['key']) <p class="error">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </section>
        @endforeach

        <button class="btn" type="submit">Regelwerte speichern</button>
        <p class="mx-1 text-sm text-muted">Was die Werte bedeuten, steht in der <a class="font-semibold underline" href="{{ route('rules.show') }}">Betriebsvereinbarung</a>.</p>
    </form>
@endsection
