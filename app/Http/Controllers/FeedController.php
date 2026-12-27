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
        $user = User::where('calendar_token', $token)->firstOrFail();
        $today = CarbonImmutable::today();

        $ics = $feed->render(
            $user,
            $today->subMonths(config('workbuddy.feed_months_back'))->startOfMonth(),
            $today->addMonths(config('workbuddy.feed_months_ahead'))->endOfMonth()->startOfDay(),
        );

        return response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="workbuddy.ics"',
            'Cache-Control' => 'private, max-age=300',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
