<?php

namespace App\Timesheet;

use Carbon\CarbonImmutable;

/**
 * Ein Vorschlag, etwas aus dem Nachweis in die App zu übernehmen.
 */
final class Proposal
{
    /**
     * @param  array<string, mixed>  $data  was angelegt oder geändert wird
     */
    public function __construct(
        /** Eindeutig je Nachweis, für das Formular. */
        public readonly string $key,
        public readonly CarbonImmutable $date,
        /** shift, absence oder wish. */
        public readonly string $target,
        /** true: Ein vorhandener Eintrag wird geändert, sonst wird neu angelegt. */
        public readonly bool $changes,
        public readonly string $title,
        public readonly string $detail,
        public readonly array $data,
        /** true: Die Dienstart wählt der Benutzer, weil der Nachweis eine Bezeichnung nennt, die die App nicht kennt. */
        public readonly bool $choice = false,
    ) {}
}
