<?php

namespace App\Account;

use App\Models\ShiftType;
use Carbon\CarbonImmutable;

/**
 * Eine Buchung auf einem Arbeitszeitkonto.
 */
final class Entry
{
    public const KINDS = [
        'shift' => 'Dienste',
        'vacation' => 'Urlaub',
        'sick' => 'Krankheit',
        'course' => 'Lehrgänge',
        'holiday' => 'Feiertage',
        'holiday_work' => 'Dienst am Feiertag',
    ];

    public function __construct(
        public readonly CarbonImmutable $date,
        public readonly string $kind,
        public readonly string $label,
        public readonly int $minutes,
        public readonly string $account = ShiftType::ACCOUNT_YEAR,
        /** Zählt in der Monatsübersicht als so viele Schichten. */
        public readonly int $shifts = 0,
    ) {}
}
