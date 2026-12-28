<?php

namespace App\Http\Controllers;

use App\Regulations\Rulebook;
use App\Schedule\Holidays;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RulesController extends Controller
{
    /** Die Betriebsvereinbarung in einfachen Worten, mit den eigenen Werten. */
    public function show(Request $request): View
    {
        $rules = Rulebook::for($request->user());

        return view('rules.show', [
            'rules' => $rules,
            'holidays' => Holidays::forYear(
                now()->year,
                $rules->state(),
                config('workbuddy.defaults.special_days'),
                $rules->int('holiday_last_weekday'),
            ),
        ]);
    }

    public function edit(Request $request): View
    {
        return view('settings.rules', [
            'rules' => Rulebook::for($request->user()),
            'defaults' => Rulebook::defaults(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $checks = [
            'state' => ['nullable', Rule::in(array_keys(Holidays::STATES))],
            'holiday_last_weekday' => ['required', Rule::in(array_keys(Rulebook::WEEKDAYS))],
        ];
        $names = ['state' => 'Bundesland', 'holiday_last_weekday' => 'Feiertage zählen'];

        foreach (Rulebook::FIELDS as $key => [, $label, , $min, $max]) {
            $checks[$key] = ['required', 'numeric', "min:{$min}", "max:{$max}"];
            $names[$key] = $label;
        }

        // Dezimalkomma annehmen.
        $request->merge(array_map(
            fn ($value) => is_string($value) ? str_replace(',', '.', trim($value)) : $value,
            $request->only(array_keys(Rulebook::FIELDS)),
        ));

        $data = $request->validate($checks, [], $names);

        foreach (array_keys(Rulebook::FIELDS) as $key) {
            $data[$key] = (float) $data[$key];
        }

        $data['holiday_last_weekday'] = (int) $data['holiday_last_weekday'];
        $data['state'] ??= null;

        Rulebook::store($request->user(), $data);

        return redirect()->route('rules.edit')->with('status', 'Regelwerte gespeichert.');
    }
}
