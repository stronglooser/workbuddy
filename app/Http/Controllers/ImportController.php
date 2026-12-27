<?php

namespace App\Http\Controllers;

use App\Import\CalendarImport;
use App\Import\UnreadableCalendar;
use App\Support\UploadProblem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ImportController extends Controller
{
    public function show(Request $request): View
    {
        return view('settings.import', [
            'waiting' => CalendarImport::for($request->user()) !== null,
            'maxMegabytes' => config('workbuddy.import.max_kilobytes') / 1024,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($problem = UploadProblem::in($request, 'calendar')) {
            return back()->withErrors(['calendar' => $problem]);
        }

        // Die Dateien kommen je nach Gerät mit unterschiedlichem Dateityp an; geprüft wird der Inhalt.
        $request->validate([
            'calendar' => ['required', 'file', 'max:'.config('workbuddy.import.max_kilobytes')],
        ], [], ['calendar' => 'Datei']);

        try {
            CalendarImport::store($request->user(), $request->file('calendar')->get());
        } catch (UnreadableCalendar $e) {
            return back()->withErrors(['calendar' => $e->getMessage()]);
        }

        return redirect()->route('import.show');
    }

    public function destroy(Request $request): RedirectResponse
    {
        CalendarImport::discard($request->user());

        return redirect()->route('import.show')->with('status', 'Datei verworfen. Es wurde nichts übernommen.');
    }
}
