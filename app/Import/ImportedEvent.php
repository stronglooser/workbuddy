<?php

namespace App\Import;

use App\Schedule\WallClock;
use Carbon\CarbonImmutable;

/**
 * Ein Termin aus einer Kalenderdatei, Zeiten als Ortszeit der Anwendung.
 */
final class ImportedEvent
{
    public function __construct(
        public readonly string $uid,
        public readonly string $title,
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
        public readonly bool $allDay,
        public readonly ?string $description = null,
        public readonly bool $recurring = false,
        /** Farbe des Symbols (#rrggbb), wenn der Termin aus einer Supershift-PDF stammt. */
        public readonly ?string $color = null,
        /** Eigene Gruppe statt des Titels, wenn mehrere Symbole gleich heißen. */
        public readonly ?string $group = null,
    ) {}

    /** Kurzer, stabiler Schlüssel: derselbe Termin bekommt bei jedem Einlesen denselben. */
    public function key(): string
    {
        return substr(hash('sha256', $this->uid.'|'.$this->start->format('Y-m-d H:i')), 0, 32);
    }

    /** Schlüssel der Gruppe: alle Termine mit gleichem Titel. */
    public function groupKey(): string
    {
        return substr(hash('sha256', $this->group ?? mb_strtolower($this->title)), 0, 16);
    }

    public function minutes(): int
    {
        return WallClock::minutesBetween($this->start, $this->end);
    }

    public function firstDay(): CarbonImmutable
    {
        return $this->start->startOfDay();
    }

    /** Letzter Kalendertag, den der Termin berührt. */
    public function lastDay(): CarbonImmutable
    {
        if ($this->end->lte($this->start)) {
            return $this->firstDay();
        }

        // Das Ende selbst gehört nicht mehr dazu: 07:00 bis 07:00 sind zwei Tage, ganztägig bis Mitternacht ist einer.
        return $this->end->subMinute()->startOfDay();
    }

    public function timeLabel(): string
    {
        return $this->allDay ? 'ganztägig' : $this->start->format('H:i').' – '.$this->end->format('H:i');
    }
}
