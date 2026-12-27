<?php

namespace App\Http\Controllers;

use App\Models\ShiftType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ShiftTypeController extends Controller
{
    public function index(Request $request): View
    {
        $types = $request->user()->shiftTypes()->get();

        return view('settings.shift-types', [
            'active' => $types->whereNull('archived_at'),
            'archived' => $types->whereNotNull('archived_at'),
            'editing' => $request->filled('bearbeiten') ? $types->firstWhere('id', $request->integer('bearbeiten')) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $user->shiftTypes()->create($this->validated($request) + ['sort' => $user->shiftTypes()->max('sort') + 1]);

        return redirect()->route('shift-types.index')->with('status', 'Dienstart angelegt.');
    }

    public function update(Request $request, int $shiftType): RedirectResponse
    {
        $request->user()->shiftTypes()->findOrFail($shiftType)->update($this->validated($request));

        return redirect()->route('shift-types.index')
            ->with('status', 'Dienstart geändert. Regeldienste übernehmen die neuen Zeiten, bereits gespeicherte Dienste bleiben, wie sie sind.');
    }

    /**
     * Dienstarten werden archiviert statt gelöscht, damit alte Dienste lesbar bleiben.
     */
    public function archive(Request $request, int $shiftType): RedirectResponse
    {
        $type = $request->user()->shiftTypes()->findOrFail($shiftType);
        $type->update(['archived_at' => $type->archived_at ? null : now()]);

        return redirect()->route('shift-types.index')
            ->with('status', $type->archived_at ? 'Dienstart archiviert.' : 'Dienstart wieder aktiv.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'short' => ['required', 'string', 'max:4'],
            'starts_at' => ['required', 'date_format:H:i'],
            'duration_hours' => ['required', 'numeric', 'min:0.25', 'max:72'],
            'credited_hours' => ['required', 'numeric', 'min:0', 'max:72'],
            'account' => ['sometimes', Rule::in(array_keys(ShiftType::ACCOUNTS))],
            'commute' => ['sometimes', 'boolean'],
            'side' => ['sometimes', 'boolean'],
        ], [], [
            'name' => 'Name',
            'short' => 'Kürzel',
            'starts_at' => 'Beginn',
            'duration_hours' => 'Dauer',
            'credited_hours' => 'Angerechnet',
            'account' => 'Konto',
        ]);

        $data['account'] ??= ShiftType::ACCOUNT_YEAR;
        // Ein nicht angehaktes Kästchen kommt nicht mit.
        $data['commute'] = $request->boolean('commute');
        $data['side'] = $request->boolean('side');
        $data['duration_minutes'] = (int) round(((float) $data['duration_hours']) * 60);
        $data['credited_minutes'] = (int) round(((float) $data['credited_hours']) * 60);
        unset($data['duration_hours'], $data['credited_hours']);

        return $data;
    }
}
