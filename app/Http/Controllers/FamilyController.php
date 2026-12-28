<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Schedule\SharedSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Übersicht für Familie und Freunde: nächste Dienste und ein Monatskalender zum
 * Blättern, nur zum Lesen. Zeigt dasselbe wie ihr Kalender-Abo.
 */
class FamilyController extends Controller
{
    public function __invoke(Request $request, string $token): Response
    {
        $user = User::where('family_token', $token)->firstOrFail();

        $now = CarbonImmutable::now();
        $today = $now->startOfDay();
        $earliest = $today->startOfMonth()->subMonths(config('workbuddy.family.months_back'));
        $latest = $today->startOfMonth()->addMonths(config('workbuddy.family.months_ahead'));

        $first = $this->month($request->query('monat'), $today);
        $first = $first->lt($earliest) ? $earliest : ($first->gt($latest) ? $latest : $first);

        $shared = SharedSchedule::for($user);
        $link = fn (CarbonImmutable $month) => route('family', ['token' => $token, 'monat' => $month->format('Y-m')]).'#kalender';

        return response()
            ->view('family.show', [
                'themeUser' => $user,
                'name' => $user->firstName(),
                'now' => $now,
                'today' => $today,
                'todayEntry' => $shared->days($today, $today)[$today->format('Y-m-d')],
                'upcoming' => $shared->upcoming($now, config('workbuddy.family.upcoming')),
                'first' => $first,
                'days' => $shared->days($first->startOfWeek(), $first->endOfMonth()->endOfWeek()->startOfDay()),
                'previousUrl' => $first->gt($earliest) ? $link($first->subMonth()) : null,
                'nextUrl' => $first->lt($latest) ? $link($first->addMonth()) : null,
                'todayUrl' => $first->isSameMonth($today) ? null : route('family', ['token' => $token]).'#kalender',
            ])
            // Der Link ist das Geheimnis: nicht an andere Seiten weitergeben, nicht in Suchmaschinen.
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private function month(mixed $value, CarbonImmutable $today): CarbonImmutable
    {
        if (is_string($value) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $m)) {
            return CarbonImmutable::create((int) $m[1], (int) $m[2], 1)->startOfDay();
        }

        return $today->startOfMonth();
    }
}
