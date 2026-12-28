<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Schedule\IcsFeed;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;

class FeedController extends Controller
{
    public function __invoke(string $token, IcsFeed $feed): Response
    {
        // Der eigene Link zeigt alles, der Link für Familie und Freunde je nach Einstellung nur Geplantes.
        $user = User::where('calendar_token', $token)->first();
        $plannedOnly = false;

        if (! $user) {
            $user = User::where('family_token', $token)->firstOrFail();
            $plannedOnly = $user->family_planned_only;
        }

        $today = CarbonImmutable::today();

        $ics = $feed->render(
            $user,
            $today->subMonths(config('workbuddy.feed_months_back'))->startOfMonth(),
            $today->addMonths(config('workbuddy.feed_months_ahead'))->endOfMonth()->startOfDay(),
            $plannedOnly,
        );

        return response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="workbuddy.ics"',
            'Cache-Control' => 'private, max-age=300',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
