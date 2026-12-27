<?php

namespace App\Schedule;

use Carbon\CarbonImmutable;

final class Holiday
{
    public function __construct(
        public readonly CarbonImmutable $date,
        public readonly string $name,
        /** Gesetzlicher Feiertag; false bei Vorfesttagen wie Heiligabend. */
        public readonly bool $legal,
        /** Wird auf dem Jahresarbeitszeitkonto gutgeschrieben. */
        public readonly bool $credited,
    ) {}
}
