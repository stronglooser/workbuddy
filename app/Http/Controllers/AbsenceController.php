<?php

namespace App\Http\Controllers;

use App\Account\YearAccount;
use App\Models\Absence;
use App\Regulations\Rulebook;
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
        $rejected = $absences->where('status', Absence::STATUS_REJECTED)->values();
        $absences = $absences->where('status', '!=', Absence::STATUS_REJECTED)->values();

        // Was zählt die Abwesenheit: Schichten nach Dienstplan oder Lehrgangstage, und wie viele Stunden?
        $rules = Rulebook::for($user);
        $counts = [];
        foreach ($absences->concat($rejected) as $absence) {
            $units = count(YearAccount::countedDates($schedule, $absence));
            $each = $rules->minutes($absence->countsDays() ? 'day_duty_hours' : 'shift_credit_hours');
            $counts[$absence->id] = ['units' => $units, 'minutes' => $units * $each];
        }

        return view('absences.index', [
            'upcoming' => $absences->filter(fn (Absence $a) => $a->ends_on->format('Y-m-d') >= $today)->values(),
            'past' => $absences->filter(fn (Absence $a) => $a->ends_on->format('Y-m-d') < $today)->reverse()->values(),
            'rejected' => $rejected->reverse()->values(),
            'counts' => $counts,
            'rules' => $rules,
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
            'status' => ['nullable', Rule::in(array_keys(Absence::STATUSES))],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'units' => ['nullable', 'integer', 'min:0', 'max:366'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], [
            'type' => 'Art',
            'status' => 'Stand',
            'starts_on' => 'Von',
            'ends_on' => 'Bis',
            'units' => 'Zählt als',
            'note' => 'Notiz',
        ]);

        // Eine eigene Zahl gibt es nur, wo Schichten oder Lehrgangstage gezählt werden.
        $counted = in_array($data['type'], [...Absence::SHIFT_BASED, 'fortbildung'], true);
        $data['units'] = $counted && isset($data['units']) ? (int) $data['units'] : null;

        $data['status'] ??= Absence::STATUS_APPROVED;

        // Übernachtung gibt es nur beim Lehrgang.
        $data['overnight'] = $data['type'] === 'fortbildung' && $request->boolean('overnight');

        return $data;
    }
}
