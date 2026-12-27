<?php

namespace App\Http\Controllers;

use App\Account\CommuteLog;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CommuteController extends Controller
{
    public function __invoke(Request $request): View
    {
        $today = CarbonImmutable::today();
        // Die Steuererklärung betrifft meist das Vorjahr, im laufenden Jahr zählt der Stand bis heute.
        $year = $request->integer('jahr') ?: $today->year;
        $year = max(2000, min(2100, $year));

        return view('commute.index', [
            'log' => CommuteLog::for($request->user(), $year, $today),
            'today' => $today,
        ]);
    }
}
