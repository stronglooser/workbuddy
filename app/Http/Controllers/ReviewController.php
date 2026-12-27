<?php

namespace App\Http\Controllers;

use App\Models\DutyOption;
use App\Review\MissionYear;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReviewController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $year = $request->integer('jahr') ?: CarbonImmutable::today()->year;
        $year = max(2000, min(2100, $year));

        // Vorschläge für die Eingabe: die eigenen Listen und alles, was schon einmal eingetragen wurde.
        $lists = DutyOption::listsFor($user);
        $suggest = fn (string $field) => array_values(array_unique([
            ...$lists[$field],
            ...$user->missions()->whereNotNull($field)->distinct()->orderBy($field)->pluck($field)->all(),
        ]));

        return view('review.index', [
            'review' => MissionYear::for($user, $year),
            'vehicles' => $suggest('vehicle'),
            'roles' => $suggest('role'),
        ]);
    }

    /**
     * Fahrzeug, Funktion und Notiz zu einem Einsatz. Die Zeiten kommen aus dem Nachweis und bleiben.
     * Leer gelassen gilt die Einteilung des Dienstes.
     */
    public function update(Request $request, int $mission): RedirectResponse
    {
        $record = $request->user()->missions()->findOrFail($mission);

        $data = $request->validate([
            'vehicle' => ['nullable', 'string', 'max:60'],
            'role' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], ['vehicle' => 'Fahrzeug', 'role' => 'Funktion', 'note' => 'Notiz']);

        $record->update([
            'vehicle' => $data['vehicle'] ?? null,
            'role' => $data['role'] ?? null,
            'note' => $data['note'] ?? null,
        ]);

        return redirect()
            ->to(route('review.index', ['jahr' => $record->date->year])."#einsatz-{$record->id}")
            ->with('status', 'Einsatz gespeichert.');
    }
}
