<?php

namespace App\Http\Controllers;

use App\Account\YearAccount;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function __invoke(Request $request): View
    {
        $today = CarbonImmutable::today();
        $year = $request->integer('jahr') ?: $today->year;
        $year = max(2000, min(2100, $year));

        return view('account.index', [
            'account' => YearAccount::for($request->user(), $year, $today),
            'today' => $today,
        ]);
    }
}
