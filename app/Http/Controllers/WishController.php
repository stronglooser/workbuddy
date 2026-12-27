<?php

namespace App\Http\Controllers;

use App\Models\Absence;
use App\Models\FreeWish;
use App\Planning\WishMonth;
use App\Planning\WishStats;
use App\Regulations\Rulebook;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WishController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $today = CarbonImmutable::today();
        $planning = WishMonth::planningMonth(Rulebook::for($user), $today);

        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('monat'))
            ? CarbonImmutable::createFromFormat('!Y-m', $request->query('monat'))
            : $planning;

        $wishMonth = WishMonth::for($user, $month, $today);

        return view('wishes.index', [
            'month' => $wishMonth,
            'planning' => $planning,
            'today' => $today,
            'stats' => WishStats::for($user, $wishMonth->first->year),
        ]);
    }

    /** Legt den Wunsch für einen Tag an oder ändert seine Art. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'kind' => ['required', Rule::in(array_keys(FreeWish::KINDS))],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], ['date' => 'Tag', 'kind' => 'Art', 'note' => 'Notiz']);

        $wish = $request->user()->freeWishes()->whereDate('date', $data['date'])->first()
            ?? $request->user()->freeWishes()->make(['date' => $data['date'], 'status' => Absence::STATUS_PLANNED]);

        $wish->kind = $data['kind'];

        if ($request->has('note')) {
            $wish->note = $data['note'] ?? null;
        }

        $wish->save();

        return $this->backTo($wish->date, 'Freiwunsch eingetragen.');
    }

    public function update(Request $request, int $wish): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Absence::STATUSES))],
        ]);

        $record = $request->user()->freeWishes()->findOrFail($wish);
        $record->update($data);

        return $this->backTo($record->date, 'Stand geändert.');
    }

    public function destroy(Request $request, int $wish): RedirectResponse
    {
        $record = $request->user()->freeWishes()->findOrFail($wish);
        $record->delete();

        return $this->backTo($record->date, 'Freiwunsch gelöscht.');
    }

    /** Alle geplanten Wünsche des Monats sind abgegeben. */
    public function submit(Request $request): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $first = CarbonImmutable::createFromFormat('!Y-m', $data['month']);

        $count = $request->user()->freeWishes()
            ->whereDate('date', '>=', $first->format('Y-m-d'))
            ->whereDate('date', '<=', $first->endOfMonth()->format('Y-m-d'))
            ->where('status', Absence::STATUS_PLANNED)
            ->update(['status' => Absence::STATUS_SUBMITTED]);

        return $this->backTo($first, $count === 1 ? 'Ein Wunsch als eingereicht markiert.' : "{$count} Wünsche als eingereicht markiert.");
    }

    private function backTo(CarbonImmutable $date, string $status): RedirectResponse
    {
        return redirect()->route('wishes.index', ['monat' => $date->format('Y-m')])->with('status', $status);
    }
}
