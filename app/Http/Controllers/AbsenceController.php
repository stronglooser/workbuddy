<?php

namespace App\Http\Controllers;

use App\Models\Absence;
use App\Schedule\Schedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AbsenceController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $schedule = Schedule::for($user);
        $today = today()->format('Y-m-d');

        $absences = $user->absences()->orderBy('starts_on')->get();

        // Wie viele Regeldienste trifft die Abwesenheit tatsächlich?
        $hits = [];
        foreach ($absences as $absence) {
            $hits[$absence->id] = ['shifts' => 0, 'possible' => 0];
            foreach ($schedule->days($absence->starts_on, $absence->ends_on) as $day) {
                foreach ($day->shifts as $shift) {
                    if ($shift->coveredByAbsence && ! $shift->isCancelled() && $day->absence?->is($absence)) {
                        $hits[$absence->id][$shift->isPossible() ? 'possible' : 'shifts']++;
                    }
                }
            }
        }

        return view('absences.index', [
            'upcoming' => $absences->filter(fn (Absence $a) => $a->ends_on->format('Y-m-d') >= $today)->values(),
            'past' => $absences->filter(fn (Absence $a) => $a->ends_on->format('Y-m-d') < $today)->reverse()->values(),
            'hits' => $hits,
            'editing' => $request->filled('bearbeiten')
                ? $user->absences()->find($request->integer('bearbeiten'))
                : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->user()->absences()->create($this->validated($request));

        return redirect()->route('absences.index')->with('status', 'Abwesenheit gespeichert.');
    }

    public function update(Request $request, int $absence): RedirectResponse
    {
        $request->user()->absences()->findOrFail($absence)->update($this->validated($request));

        return redirect()->route('absences.index')->with('status', 'Abwesenheit geändert.');
    }

    public function destroy(Request $request, int $absence): RedirectResponse
    {
        $request->user()->absences()->findOrFail($absence)->delete();

        return redirect()->route('absences.index')->with('status', 'Abwesenheit gelöscht.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Absence::TYPES))],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], [
            'type' => 'Art',
            'starts_on' => 'Von',
            'ends_on' => 'Bis',
            'note' => 'Notiz',
        ]);

        // Übernachtung gibt es nur beim Lehrgang.
        $data['overnight'] = $data['type'] === 'fortbildung' && $request->boolean('overnight');

        return $data;
    }
}
