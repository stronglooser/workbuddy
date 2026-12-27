<?php

namespace App\Http\Controllers;

use App\Account\YearAccount;
use App\Planning\WishMonth;
use App\Regulations\Rulebook;
use App\Schedule\Schedule;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StartController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $now = CarbonImmutable::now();
        $today = $now->startOfDay();
        $schedule = Schedule::for($user);

        // Nebendienste wie Winterdienst zählen nicht als Dienst.
        $duty = fn (array $shifts) => array_values(array_filter($shifts, fn ($shift) => ! $shift->type->side));
        $monthShifts = $duty($schedule->activeShifts($today->startOfMonth(), $today->endOfMonth()->startOfDay()));
        $yearShifts = $duty($schedule->activeShifts($today->startOfYear(), $today->endOfYear()->startOfDay()));

        return view('start', [
            'now' => $now,
            'today' => $today,
            'todayEntry' => $schedule->day($today),
            'next' => $schedule->upcoming($now)[0] ?? null,
            'week' => $schedule->days($today->startOfWeek(), $today->endOfWeek()->startOfDay()),
            'monthCount' => count($monthShifts),
            'monthDone' => count(array_filter($monthShifts, fn ($shift) => $shift->endsAt->lte($now))),
            'monthMinutes' => array_sum(array_map(fn ($shift) => $shift->credited(), $monthShifts)),
            'yearCount' => count($yearShifts),
            'yearMinutes' => array_sum(array_map(fn ($shift) => $shift->credited(), $yearShifts)),
            'account' => YearAccount::for($user, $today->year, $today),
            'wishMonth' => WishMonth::for($user, WishMonth::planningMonth(Rulebook::for($user), $today), $today),
            'nextAbsence' => $user->absences()->counting()->whereDate('ends_on', '>=', $today->format('Y-m-d'))->orderBy('starts_on')->first(),
        ]);
    }
}
