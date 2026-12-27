<?php

namespace App\Http\Controllers;

use App\Account\YearAccount;
use App\Planning\VacationPlanner;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VacationPlannerController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $today = CarbonImmutable::today();
        $year = max(2000, min(2100, $request->integer('jahr') ?: $today->year + 1));
        $planner = VacationPlanner::for($user);
        $account = YearAccount::for($user, $year, $today);
        $rules = $account->rules;

        $search = $request->validate([
            'von' => ['nullable', 'date_format:Y-m-d'],
            'bis' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:von'],
            'monat' => ['nullable', 'integer', 'min:1', 'max:12'],
            'schichten' => ['nullable', 'integer', 'min:1', 'max:60'],
        ], [], ['von' => 'Frei von', 'bis' => 'Frei bis', 'monat' => 'Monat', 'schichten' => 'Urlaubsschichten']);

        $withBu = ! $request->boolean('ohne_bu');
        $results = null;
        $heading = null;

        if (! empty($search['von']) && ! empty($search['bis'])) {
            $from = CarbonImmutable::parse($search['von']);
            $to = CarbonImmutable::parse($search['bis']);

            if ($from->diffInDays($to) <= 62) {
                $results = $planner->cover($from, $to, $withBu);
                $heading = 'Frei vom '.$from->isoFormat('D.M.').' bis '.$to->isoFormat('D.M.YYYY');
            }
        } elseif (! empty($search['monat'])) {
            $first = CarbonImmutable::create($year, (int) $search['monat'], 1);
            $shifts = (int) ($search['schichten'] ?? $rules->int('vacation_block_min_shifts'));
            $options = $planner->options($first, $first->endOfMonth()->startOfDay(), $shifts, $withBu);

            // Die besten ohne BU-Tage zuerst, dann die besten mit.
            $plain = array_slice(array_values(array_filter($options, fn ($option) => $option->buDays() === 0)), 0, 3);
            $bu = array_slice(array_values(array_filter($options, fn ($option) => $option->buDays() > 0)), 0, 5);
            $results = [...$plain, ...$bu];
            $heading = $shifts.' '.($shifts === 1 ? 'Urlaubsschicht' : 'Urlaubsschichten').' im '.$first->isoFormat('MMMM YYYY');
        }

        $lastOfYear = CarbonImmutable::create($year, 12, 31);

        return view('vacation.index', [
            'year' => $year,
            'today' => $today,
            'rules' => $rules,
            'account' => $account,
            'blocks' => $planner->blocks($year),
            'hints' => $planner->yearHints($year),
            'table' => $planner->bestBySize($year),
            'results' => $results,
            'heading' => $heading,
            'withBu' => $withBu,
            'search' => $search,
            'provisional' => (bool) $planner->provisionalOn($lastOfYear),
            'hasPlan' => $planner->planDates(CarbonImmutable::create($year, 1, 1), $lastOfYear) !== [],
        ]);
    }

    /** Übernimmt einen Vorschlag als geplanten Urlaub samt BU-Tagen. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'first' => ['required', 'date_format:Y-m-d'],
            'shifts' => ['required', 'integer', 'min:1', 'max:60'],
            'bu_before' => ['required', 'integer', 'min:0', 'max:31'],
            'bu_after' => ['required', 'integer', 'min:0', 'max:31'],
        ]);

        $planner = VacationPlanner::for($request->user());
        $option = $planner->option(CarbonImmutable::parse($data['first']), (int) $data['shifts'], (int) $data['bu_before'], (int) $data['bu_after']);

        if (! $option) {
            return back()->with('status', 'Der Vorschlag passt nicht mehr zu deinen Einträgen. Bitte neu suchen.');
        }

        $planner->apply($option);

        return redirect()
            ->route('vacation.index', ['jahr' => $option->from->year])
            ->with('status', 'Als geplant eingetragen. Unter Abwesenheiten kannst du den Stand ändern.');
    }
}
