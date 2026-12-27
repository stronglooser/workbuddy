<?php

namespace App\Timesheet;

/**
 * Ein Ergebnis der Prüfung: etwas stimmt, weicht ab oder ist nur ein Hinweis.
 */
final class Finding
{
    public const OK = 'ok';

    public const DEVIATION = 'abweichung';

    public const NOTE = 'hinweis';

    public function __construct(
        public readonly string $level,
        public readonly string $text,
        public readonly ?string $title = null,
    ) {}

    public function isDeviation(): bool
    {
        return $this->level === self::DEVIATION;
    }
}
