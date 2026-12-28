<?php

namespace App\Schedule;

use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Kalender-Abo im iCalendar-Format (RFC 5545).
 */
final class IcsFeed
{
    /**
     * @param  bool  $plannedOnly  Nur der geplante Stand: Ungeplante Abwesenheiten wie Krankheit
     *                             fehlen, der Dienst des Tages bleibt stehen, Notizen entfallen.
     */
    public function render(User $user, CarbonImmutable $from, CarbonImmutable $to, bool $plannedOnly = false): string
    {
        $unplanned = $plannedOnly ? config('workbuddy.feed_unplanned_absences', []) : [];

        $timezone = config('app.timezone');
        $stamp = CarbonImmutable::now('UTC')->format('Ymd\THis\Z');

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//workbuddy//Dienste//DE',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:'.$this->escape('Dienste '.$user->firstName()),
            'X-WR-TIMEZONE:'.$timezone,
            'REFRESH-INTERVAL;VALUE=DURATION:PT1H',
            'X-PUBLISHED-TTL:PT1H',
            ...$this->timezoneBlock($timezone),
        ];

        $seenAbsences = [];

        foreach (Schedule::for($user)->days($from, $to) as $day) {
            $absence = $day->absence;

            if ($absence && in_array($absence->type, $unplanned, true)) {
                $absence = null;
            }

            foreach ($day->shifts as $shift) {
                // Ohne die ausgeblendete Abwesenheit steht der Dienst da wie geplant.
                $hidden = $shift->isCancelled() || $shift->isPossible() || ($shift->coveredByAbsence && $absence);

                if ($hidden) {
                    continue;
                }

                $uid = $shift->record && ! $shift->fromRule()
                    ? "dienst-{$user->id}-m{$shift->record->id}"
                    : "dienst-{$user->id}-".$shift->date->format('Ymd');

                array_push($lines,
                    'BEGIN:VEVENT',
                    "UID:{$uid}@workbuddy",
                    "DTSTAMP:{$stamp}",
                    "DTSTART;TZID={$timezone}:".$shift->startsAt->format('Ymd\THis'),
                    "DTEND;TZID={$timezone}:".$shift->endsAt->format('Ymd\THis'),
                    'SUMMARY:'.$this->escape($shift->type->name),
                );

                if ($shift->note() && ! $plannedOnly) {
                    $lines[] = 'DESCRIPTION:'.$this->escape($shift->note());
                }

                $lines[] = 'END:VEVENT';
            }

            if ($absence && ! isset($seenAbsences[$absence->id])) {
                $seenAbsences[$absence->id] = true;

                array_push($lines,
                    'BEGIN:VEVENT',
                    "UID:abwesenheit-{$user->id}-{$absence->id}@workbuddy",
                    "DTSTAMP:{$stamp}",
                    'DTSTART;VALUE=DATE:'.$absence->starts_on->format('Ymd'),
                    // Das Ende ganztägiger Termine ist der Tag danach.
                    'DTEND;VALUE=DATE:'.$absence->ends_on->addDay()->format('Ymd'),
                    'SUMMARY:'.$this->escape($absence->label()),
                    'TRANSP:TRANSPARENT',
                );

                if ($absence->note && ! $plannedOnly) {
                    $lines[] = 'DESCRIPTION:'.$this->escape($absence->note);
                }

                $lines[] = 'END:VEVENT';
            }
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map($this->fold(...), $lines))."\r\n";
    }

    private function escape(string $text): string
    {
        return str_replace(
            ['\\', ';', ',', "\r\n", "\n", "\r"],
            ['\\\\', '\\;', '\\,', '\\n', '\\n', '\\n'],
            $text,
        );
    }

    /** Zeilen sind höchstens 75 Bytes lang; Fortsetzungen beginnen mit einem Leerzeichen. */
    private function fold(string $line): string
    {
        $parts = [];
        $limit = 75;

        while (strlen($line) > $limit) {
            $part = mb_strcut($line, 0, $limit, 'UTF-8');
            $parts[] = $part;
            $line = substr($line, strlen($part));
            $limit = 74;
        }

        $parts[] = $line;

        return implode("\r\n ", $parts);
    }

    /** @return list<string> */
    private function timezoneBlock(string $timezone): array
    {
        // Mitteleuropäische Zeit mit Sommerzeit; für andere Zonen genügt die TZID.
        if (! in_array($timezone, ['Europe/Berlin', 'Europe/Vienna', 'Europe/Zurich'], true)) {
            return [];
        }

        return [
            'BEGIN:VTIMEZONE',
            "TZID:{$timezone}",
            'BEGIN:DAYLIGHT',
            'TZOFFSETFROM:+0100',
            'TZOFFSETTO:+0200',
            'TZNAME:CEST',
            'DTSTART:19700329T020000',
            'RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU',
            'END:DAYLIGHT',
            'BEGIN:STANDARD',
            'TZOFFSETFROM:+0200',
            'TZOFFSETTO:+0100',
            'TZNAME:CET',
            'DTSTART:19701025T030000',
            'RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU',
            'END:STANDARD',
            'END:VTIMEZONE',
        ];
    }
}
