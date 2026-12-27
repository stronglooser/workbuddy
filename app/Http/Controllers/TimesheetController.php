<?php

namespace App\Http\Controllers;

use App\Models\Timesheet;
use App\Support\UploadProblem;
use App\Timesheet\Adoption;
use App\Timesheet\Check;
use App\Timesheet\Reader;
use App\Timesheet\UnreadableTimesheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TimesheetController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $timesheets = $user->timesheets()->orderByDesc('month')->get();
        $timesheets->each->rereadIfOutdated();

        $rows = $timesheets->map(function (Timesheet $timesheet) use ($user, $timesheets) {
            $statement = $timesheet->statement();

            return [
                'timesheet' => $timesheet,
                'statement' => $statement,
                'check' => Check::run($user, $statement, $this->previous($timesheets, $timesheet)?->statement()),
                'open' => count(array_filter(Adoption::for($user, $statement)->proposals(), fn ($proposal) => ! $proposal->changes)),
            ];
        });

        return view('timesheets.index', [
            'rows' => $rows,
            'maxMegabytes' => config('workbuddy.timesheet.max_kilobytes') / 1024,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($problem = UploadProblem::in($request, 'files')) {
            return back()->withErrors(['files' => $problem]);
        }

        // Geprüft wird der Inhalt, nicht der Dateityp, den das Gerät meldet.
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:'.config('workbuddy.timesheet.max_files')],
            'files.*' => ['file', 'max:'.config('workbuddy.timesheet.max_kilobytes')],
        ], [], ['files' => 'Dateien', 'files.*' => 'Datei']);

        $user = $request->user();
        $read = [];
        $failed = [];

        foreach ($request->file('files') as $file) {
            $content = $file->get();

            try {
                if (! Reader::accepts($content)) {
                    throw new UnreadableTimesheet('Das ist keine PDF.');
                }

                $statement = (new Reader)->read($content);
            } catch (UnreadableTimesheet $e) {
                $failed[] = $file->getClientOriginalName().': '.$e->getMessage();

                continue;
            }

            $month = $statement->month();
            $timesheet = $user->timesheets()->whereDate('month', $month->format('Y-m-d'))->first()
                ?? $user->timesheets()->make(['month' => $month]);

            // Ein neuerer Nachweis desselben Monats ersetzt den alten samt PDF.
            $path = $timesheet->file_path ?? "timesheets/{$user->id}/{$month->format('Y-m')}-".Str::lower(Str::random(20)).'.pdf';
            Storage::disk('local')->put($path, $content);

            $timesheet->fill(['data' => $statement->toArray() + ['reader' => Reader::VERSION], 'file_path' => $path])->save();
            $read[] = $timesheet;
        }

        if ($read === []) {
            return back()->withErrors(['files' => implode(' ', $failed)]);
        }

        $names = implode(', ', array_map(fn (Timesheet $timesheet) => $timesheet->title(), $read));
        $status = (count($read) === 1 ? 'Nachweis gelesen: ' : 'Nachweise gelesen: ').$names.'.';

        if ($failed !== []) {
            $status .= ' Nicht lesbar: '.implode(' ', $failed);
        }

        return count($read) === 1
            ? redirect()->route('timesheets.show', $read[0]->id)->with('status', $status)
            : redirect()->route('timesheets.index')->with('status', $status);
    }

    public function show(Request $request, int $timesheet): View
    {
        $user = $request->user();
        $timesheet = $user->timesheets()->findOrFail($timesheet);
        $timesheet->rereadIfOutdated();
        $statement = $timesheet->statement();

        return view('timesheets.show', [
            'timesheet' => $timesheet,
            'statement' => $statement,
            'check' => Check::run($user, $statement, $this->previous($user->timesheets()->get(), $timesheet)?->statement()),
            'proposals' => Adoption::for($user, $statement)->proposals(),
            'shiftTypes' => $user->shiftTypes()->active()->orderBy('sort')->get(),
            'hasFile' => $timesheet->file_path && Storage::disk('local')->exists($timesheet->file_path),
        ]);
    }

    /** Die abgelegte PDF, nur für das eigene Konto. */
    public function file(Request $request, int $timesheet): StreamedResponse
    {
        $timesheet = $request->user()->timesheets()->findOrFail($timesheet);

        abort_unless($timesheet->file_path && Storage::disk('local')->exists($timesheet->file_path), 404);

        return Storage::disk('local')->response(
            $timesheet->file_path,
            'Zeitnachweis-'.$timesheet->month->format('Y-m').'.pdf',
            ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'],
        );
    }

    public function adopt(Request $request, int $timesheet): RedirectResponse
    {
        $timesheet = $request->user()->timesheets()->findOrFail($timesheet);
        $timesheet->rereadIfOutdated();
        $data = $request->validate(['keys' => ['nullable', 'array'], 'keys.*' => ['string', 'max:40'], 'types' => ['nullable', 'array'], 'types.*' => ['integer']]);

        $result = Adoption::for($request->user(), $timesheet->statement())->apply($data['keys'] ?? [], $data['types'] ?? []);

        $parts = [];

        if ($result['created'] > 0) {
            $parts[] = $result['created'] === 1 ? '1 Eintrag übernommen' : "{$result['created']} Einträge übernommen";
        }

        if ($result['changed'] > 0) {
            $parts[] = $result['changed'] === 1 ? '1 Eintrag angeglichen' : "{$result['changed']} Einträge angeglichen";
        }

        return redirect()->route('timesheets.show', $timesheet->id)
            ->with('status', $parts === [] ? 'Nichts ausgewählt, es wurde nichts übernommen.' : implode(', ', $parts).'.');
    }

    public function destroy(Request $request, int $timesheet): RedirectResponse
    {
        $timesheet = $request->user()->timesheets()->findOrFail($timesheet);

        if ($timesheet->file_path) {
            Storage::disk('local')->delete($timesheet->file_path);
        }

        $title = $timesheet->title();
        $timesheet->delete();

        return redirect()->route('timesheets.index')->with('status', "Nachweis {$title} gelöscht. Übernommene Dienste und Abwesenheiten bleiben.");
    }

    /**
     * Der Nachweis des Vormonats, für die Prüfung des Kontostands.
     *
     * @param  Collection<int, Timesheet>  $timesheets
     */
    private function previous($timesheets, Timesheet $timesheet): ?Timesheet
    {
        $month = $timesheet->month->subMonthNoOverflow()->format('Y-m');

        return $timesheets->first(fn (Timesheet $other) => $other->month->format('Y-m') === $month);
    }
}
