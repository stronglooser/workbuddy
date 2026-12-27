<?php

namespace App\Http\Controllers;

use App\Models\DutyOption;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\View\View;

/** Auswahllisten für die Einteilung am Dienst: Wachen, Fahrzeuge, Funktionen, Übungsarten. */
class DutyOptionController extends Controller
{
    public function index(Request $request): View
    {
        $options = $request->user()->dutyOptions()->get();

        return view('settings.duty-options', [
            'lists' => $options->groupBy('kind'),
            'editing' => $request->filled('bearbeiten') ? $options->firstWhere('id', $request->integer('bearbeiten')) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $kind = (string) $request->input('kind');

        $data = $request->validateWithBag("neu-{$kind}", [
            'kind' => ['required', Rule::in(array_keys(DutyOption::KINDS))],
            'name' => ['required', 'string', 'max:60', $this->unique($user, $kind)],
        ], ['name.unique' => 'Diesen Eintrag gibt es schon.'], ['name' => 'Name']);

        $user->dutyOptions()->create($data + [
            'sort' => (int) $user->dutyOptions()->where('kind', $kind)->max('sort') + 1,
        ]);

        return redirect()->to(route('duty-options.index')."#{$kind}")->with('status', "{$data['name']} steht jetzt in der Liste.");
    }

    /** Umbenennen wirkt auch auf alles, was schon unter dem alten Namen eingetragen ist. */
    public function update(Request $request, int $option): RedirectResponse
    {
        $user = $request->user();
        $record = $user->dutyOptions()->findOrFail($option);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', $this->unique($user, $record->kind)->ignore($record->id)],
        ], ['name.unique' => 'Diesen Eintrag gibt es schon.'], ['name' => 'Name']);

        $old = $record->name;
        $new = $data['name'];

        DB::transaction(function () use ($user, $record, $old, $new) {
            $record->update(['name' => $new]);

            if ($old === $new) {
                return;
            }

            if ($record->kind === DutyOption::KIND_EXERCISE) {
                $user->shifts()->whereNotNull('exercises')->get()->each(function (Shift $shift) use ($old, $new) {
                    $shift->update(['exercises' => array_map(
                        fn (array $exercise) => $exercise['name'] === $old ? ['name' => $new] + $exercise : $exercise,
                        $shift->exerciseList(),
                    )]);
                });

                return;
            }

            $user->shifts()->where($record->kind, $old)->update([$record->kind => $new]);

            if ($record->kind !== DutyOption::KIND_STATION) {
                $user->missions()->where($record->kind, $old)->update([$record->kind => $new]);
            }
        });

        return redirect()->to(route('duty-options.index')."#{$record->kind}")
            ->with('status', $old === $new ? 'Gespeichert.' : "Aus {$old} wurde {$new}, auch bei allen bisherigen Einträgen.");
    }

    /** Der Eintrag verschwindet nur aus der Auswahl; was an Diensten und Einsätzen steht, bleibt. */
    public function destroy(Request $request, int $option): RedirectResponse
    {
        $record = $request->user()->dutyOptions()->findOrFail($option);
        $record->delete();

        return redirect()->to(route('duty-options.index')."#{$record->kind}")
            ->with('status', "{$record->name} steht nicht mehr zur Auswahl. Bisherige Einträge bleiben erhalten.");
    }

    private function unique(User $user, string $kind): Unique
    {
        return Rule::unique('duty_options', 'name')->where('user_id', $user->id)->where('kind', $kind);
    }
}
