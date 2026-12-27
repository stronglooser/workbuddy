<?php

namespace App\Timesheet;

use App\Models\Mission;
use App\Models\User;
use App\Schedule\WallClock;
use Carbon\CarbonImmutable;

/**
 * Macht aus den Uhrzeiten der Einsatzzeilen eines Tages echte Zeitpunkte und
 * erkennt, ob der Dienst wegen eines Einsatzes später endete als zum Dienstwechsel.
 *
 * Der Nachweis nennt nur Uhrzeiten. Bei einem Dienst über Nacht gehört eine
 * Uhrzeit vor dem Dienstbeginn zum Folgetag. Liegt sie zwischen Dienstbeginn
 * und einem verspäteten Dienstende, ist sie nicht eindeutig: Dann gilt der
 * Folgetag, denn das späte Ende braucht einen Grund.
 */
final class MissionTimes
{
    /**
     * Uhrzeit des Dienstwechsels beim 24-Stunden-Dienst dieses Benutzers, null: keine passende Dienstart.
     */
    public static function shiftChange(User $user): ?string
    {
        $config = config('workbuddy.timesheet');
        $key = $config['plan_types'][$config['full_shift_plans'][0] ?? ''] ?? null;

        return $key ? $user->shiftTypes()->get()->firstWhere('key', $key)?->starts_at : null;
    }

    /**
     * Einsätze und Nachbesprechungen des Tages mit Beginn und Ende.
     *
     * @return list<array{kind: string, start: CarbonImmutable, end: CarbonImmutable}>
     */
    public static function of(StatementDay $day, ?string $shiftChange): array
    {
        $debriefs = array_map(
            fn (array $detail) => [$detail[1], $detail[2]],
            $day->detailsNamed(config('workbuddy.timesheet.debriefs')),
        );

        $spans = [
            ...self::resolve($day, $day->missions, $shiftChange, Mission::KIND_MISSION),
            ...self::resolve($day, $debriefs, $shiftChange, Mission::KIND_DEBRIEF),
        ];

        usort($spans, fn (array $a, array $b) => [$a['start'], $a['kind']] <=> [$b['start'], $b['kind']]);

        return $spans;
    }

    /**
     * Endete der 24-Stunden-Dienst wegen eines Einsatzes oder einer Nachbesprechung nach dem Dienstwechsel?
     *
     * @return array{regular: CarbonImmutable, until: CarbonImmutable, minutes: int, overtime: ?float}|null
     *                                                                                                      overtime: Überstunden, die der Nachweis für den Tag ausweist
     */
    public static function lateEnd(StatementDay $day, ?string $shiftChange): ?array
    {
        if ($shiftChange === null || ! self::isFullShift($day) || ! $day->from) {
            return null;
        }

        [$regular] = WallClock::span($day->date->addDay(), $shiftChange, 0);
        $until = null;

        foreach (self::of($day, $shiftChange) as $span) {
            if ($span['end']->gt($regular) && ($until === null || $span['end']->gt($until))) {
                $until = $span['end'];
            }
        }

        if ($until === null) {
            return null;
        }

        // Ausgestempelt wird nach dem Einsatz: Die Stempelzeit zählt, wenn sie noch später liegt.
        if (self::stampedLate($day, $shiftChange)) {
            [$stamped] = WallClock::span($day->date->addDay(), $day->to, 0);
            $until = $stamped->gt($until) ? $stamped : $until;
        }

        return [
            'regular' => $regular,
            'until' => $until,
            'minutes' => WallClock::minutesBetween($regular, $until),
            'overtime' => $day->value('overtime'),
        ];
    }

    /**
     * Der Hinweis zum verspäteten Dienstende in Worten.
     *
     * @param  array{regular: CarbonImmutable, until: CarbonImmutable, minutes: int, overtime: ?float}  $late
     */
    public static function lateEndText(array $late): string
    {
        $minutes = $late['minutes'] === 1 ? '1 Minute' : "{$late['minutes']} Minuten";
        $stated = $late['overtime'] !== null && $late['overtime'] > 0
            ? 'Im Nachweis stehen für den Tag '.number_format($late['overtime'], 2, ',', '.')."\u{a0}h Überstunden."
            : 'Im Nachweis stehen für den Tag keine Überstunden.';

        return "Der Dienst endete wegen eines Einsatzes erst um {$late['until']->format('H:i')} Uhr statt um {$late['regular']->format('H:i')} Uhr, also {$minutes} später. "
            ."Das gehört aufs Überstundenkonto, und dafür musst du Mehrarbeit beantragen. {$stated}";
    }

    /**
     * @param  list<array{0: string, 1: string}>  $rows  Beginn und Ende als Uhrzeit, in der Reihenfolge des Nachweises
     * @return list<array{kind: string, start: CarbonImmutable, end: CarbonImmutable}>
     */
    private static function resolve(StatementDay $day, array $rows, ?string $shiftChange, string $kind): array
    {
        $overnight = $day->from && $day->to && (self::isFullShift($day) || $day->to <= $day->from);
        $late = self::stampedLate($day, $shiftChange);
        $spans = [];
        $cursor = null;

        foreach (self::joinAcrossMidnight($rows) as [$from, $to]) {
            [$start] = WallClock::span($day->date, $from, 0);

            if ($overnight && ($from < $day->from || ($late && $from < $day->to))) {
                $start = $start->addDay();
            }

            // Die Zeilen stehen in zeitlicher Folge: Was früher beginnt als das vorige endet, liegt am Folgetag.
            if ($cursor !== null && $start->lt($cursor)) {
                $start = $start->addDay();
            }

            [$end] = WallClock::span($start->startOfDay(), $to, 0);
            $end = $end->lt($start) ? $end->addDay() : $end;

            $spans[] = ['kind' => $kind, 'start' => $start, 'end' => $end];
            $cursor = $end;
        }

        return $spans;
    }

    /**
     * Über Mitternacht steht derselbe Einsatz manchmal in zwei Zeilen: bis 00:00 und ab 00:00.
     *
     * @param  list<array{0: string, 1: string}>  $rows
     * @return list<array{0: string, 1: string}>
     */
    private static function joinAcrossMidnight(array $rows): array
    {
        $joined = [];

        foreach ($rows as $row) {
            $last = array_key_last($joined);

            if ($last !== null && $joined[$last][1] === '00:00' && $row[0] === '00:00') {
                $joined[$last][1] = $row[1];
            } else {
                $joined[] = [$row[0], $row[1]];
            }
        }

        return $joined;
    }

    private static function isFullShift(StatementDay $day): bool
    {
        return in_array($day->plan, config('workbuddy.timesheet.full_shift_plans'), true);
    }

    /** Wurde am Morgen nach dem 24-Stunden-Dienst erst nach dem Dienstwechsel ausgestempelt? */
    private static function stampedLate(StatementDay $day, ?string $shiftChange): bool
    {
        if ($shiftChange === null || ! self::isFullShift($day) || ! $day->to || $day->to <= $shiftChange) {
            return false;
        }

        [$change] = WallClock::span($day->date, $shiftChange, 0);
        [$out] = WallClock::span($day->date, $day->to, 0);

        return WallClock::minutesBetween($change, $out) <= config('workbuddy.timesheet.late_end_max_minutes');
    }
}
