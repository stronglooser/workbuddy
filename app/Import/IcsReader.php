<?php

namespace App\Import;

use Carbon\CarbonImmutable;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Liest Termine aus einer Kalenderdatei im iCalendar-Format (RFC 5545),
 * wie sie Apple Kalender, Google Kalender und Outlook ausgeben.
 */
final class IcsReader
{
    public function __construct(private readonly string $timezone) {}

    /**
     * @return list<ImportedEvent> nach Beginn sortiert
     *
     * @throws UnreadableCalendar
     */
    public function read(string $content): array
    {
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'ISO-8859-1');
        }

        // Fortsetzungszeilen beginnen mit Leerzeichen oder Tabulator.
        $content = preg_replace('/\r\n?|\n/', "\n", $content);
        $content = preg_replace('/\n[ \t]/', '', $content);

        if (! str_contains($content, 'BEGIN:VCALENDAR')) {
            throw new UnreadableCalendar('Das ist weder eine PDF aus Supershift noch eine Kalenderdatei (.ics).');
        }

        $events = [];
        $current = null;
        $nested = 0;

        foreach (explode("\n", $content) as $line) {
            $upper = strtoupper(trim($line));

            if ($current === null) {
                if ($upper === 'BEGIN:VEVENT') {
                    $current = [];
                    $nested = 0;
                }

                continue;
            }

            // Erinnerungen und andere Blöcke im Termin überspringen.
            if (str_starts_with($upper, 'BEGIN:')) {
                $nested++;

                continue;
            }

            if ($upper === 'END:VEVENT') {
                if ($event = $this->event($current)) {
                    $events[$event->key()] = $event;
                }
                $current = null;

                continue;
            }

            if (str_starts_with($upper, 'END:')) {
                $nested = max(0, $nested - 1);

                continue;
            }

            if ($nested === 0 && preg_match('/^([A-Za-z0-9-]+)((?:;[^=;:]+=(?:"[^"]*"|[^;:]*))*):(.*)$/s', $line, $m)) {
                $current[strtoupper($m[1])] ??= ['params' => $this->params($m[2]), 'value' => trim($m[3])];
            }
        }

        $events = array_values($events);
        usort($events, fn (ImportedEvent $a, ImportedEvent $b) => [$a->start, $a->title] <=> [$b->start, $b->title]);

        return $events;
    }

    /** @param array<string, array{params: array<string, string>, value: string}> $props */
    private function event(array $props): ?ImportedEvent
    {
        if (! isset($props['DTSTART']) || strtoupper($props['STATUS']['value'] ?? '') === 'CANCELLED') {
            return null;
        }

        $allDay = $this->isDate($props['DTSTART']);
        $start = $this->time($props['DTSTART']);

        if (! $start) {
            return null;
        }

        $end = isset($props['DTEND']) ? $this->time($props['DTEND']) : null;

        if (! $end && isset($props['DURATION'])) {
            try {
                $end = $start->add(new DateInterval(ltrim($props['DURATION']['value'], '+')));
            } catch (Throwable) {
                $end = null;
            }
        }

        $end ??= $allDay ? $start->addDay() : $start;

        if ($end->lt($start)) {
            $end = $start;
        }

        $title = trim($this->text($props['SUMMARY']['value'] ?? ''));
        $description = trim($this->text($props['DESCRIPTION']['value'] ?? ''));
        $uid = $props['UID']['value'] ?? '';

        return new ImportedEvent(
            uid: $uid !== '' ? $uid : hash('sha256', $title.'|'.$start->format('c')),
            title: $title !== '' ? mb_substr($title, 0, 120) : 'Ohne Titel',
            start: $start,
            end: $end,
            allDay: $allDay,
            description: $description !== '' ? $description : null,
            recurring: isset($props['RRULE']),
        );
    }

    /** @param array{params: array<string, string>, value: string} $prop */
    private function isDate(array $prop): bool
    {
        return strtoupper($prop['params']['VALUE'] ?? '') === 'DATE' || preg_match('/^\d{8}$/', $prop['value']) === 1;
    }

    /**
     * Zeitpunkt als Ortszeit der Anwendung. Zeiten in UTC oder einer anderen
     * Zone werden umgerechnet, Zeiten ohne Zone gelten, wie sie dastehen.
     *
     * @param  array{params: array<string, string>, value: string}  $prop
     */
    private function time(array $prop): ?CarbonImmutable
    {
        if (! preg_match('/^(\d{4})(\d{2})(\d{2})(?:T(\d{2})(\d{2})(\d{2})?(Z)?)?$/i', $prop['value'], $m)) {
            return null;
        }

        if (! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        $local = sprintf('%s-%s-%s %s:%s:00', $m[1], $m[2], $m[3], $m[4] ?? '00', $m[5] ?? '00');
        $zone = ! empty($m[7]) ? 'UTC' : ($prop['params']['TZID'] ?? null);

        if (isset($m[4]) && $zone !== null && $zone !== $this->timezone) {
            try {
                $local = (new DateTimeImmutable($local, new DateTimeZone($zone)))
                    ->setTimezone(new DateTimeZone($this->timezone))
                    ->format('Y-m-d H:i:s');
            } catch (Throwable) {
                // Unbekannte Zone: die Zeit gilt, wie sie dasteht.
            }
        }

        try {
            return CarbonImmutable::parse($local);
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string, string> */
    private function params(string $raw): array
    {
        $params = [];

        if (preg_match_all('/;([^=;:]+)=("[^"]*"|[^;:]*)/', $raw, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $params[strtoupper($match[1])] = trim($match[2], '"');
            }
        }

        return $params;
    }

    private function text(string $value): string
    {
        return preg_replace_callback('/\\\\(.)/su', fn ($m) => match ($m[1]) {
            'n', 'N' => "\n",
            default => $m[1],
        }, $value);
    }
}
