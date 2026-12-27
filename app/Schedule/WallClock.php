<?php

namespace App\Schedule;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Dienstzeiten gelten nach der Uhr an der Wand: ein 24-h-Dienst geht von
 * 07:00 bis 07:00, auch in der Nacht der Zeitumstellung.
 */
final class WallClock
{
    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function span(CarbonImmutable $date, string $time, int $minutes): array
    {
        $utc = new DateTimeZone('UTC');
        $start = new DateTimeImmutable($date->format('Y-m-d').' '.$time.':00', $utc);
        $end = $start->modify("+{$minutes} minutes");

        return [
            CarbonImmutable::parse($start->format('Y-m-d H:i:s')),
            CarbonImmutable::parse($end->format('Y-m-d H:i:s')),
        ];
    }

    public static function minutesBetween(CarbonImmutable $start, CarbonImmutable $end): int
    {
        $utc = new DateTimeZone('UTC');
        $a = new DateTimeImmutable($start->format('Y-m-d H:i:s'), $utc);
        $b = new DateTimeImmutable($end->format('Y-m-d H:i:s'), $utc);

        return intdiv($b->getTimestamp() - $a->getTimestamp(), 60);
    }
}
