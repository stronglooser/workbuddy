<?php

namespace App\Timesheet;

use Carbon\CarbonImmutable;

/**
 * Ein Tag des Nachweises neben dem, was in der App für den Tag steht.
 */
final class DayCheck
{
    /** @var list<Finding> */
    public array $issues = [];

    public function __construct(
        public readonly CarbonImmutable $date,
        public readonly StatementDay $day,
        /** Art des Tages laut Nachweis: work, standby, vacation, sick, bu, wish1, wish2, holiday, rest, other. */
        public readonly string $kind,
        /** Was in der App an dem Tag steht, in Worten. */
        public readonly string $appLabel,
        /** In der App auf das Jahresarbeitszeitkonto gebuchte Minuten. */
        public readonly int $appMinutes,
        /** Der Nachweis ist für diesen Tag noch vorläufig. */
        public readonly bool $provisional,
    ) {}

    public function add(string $level, string $text): void
    {
        $this->issues[] = new Finding($level, $text);
    }

    public function hasDeviation(): bool
    {
        foreach ($this->issues as $issue) {
            if ($issue->isDeviation()) {
                return true;
            }
        }

        return false;
    }

    /** abweichung, vorlaeufig, hinweis oder ok. */
    public function status(): string
    {
        return match (true) {
            $this->issues === [] => 'ok',
            $this->provisional => 'vorlaeufig',
            $this->hasDeviation() => Finding::DEVIATION,
            default => Finding::NOTE,
        };
    }
}
