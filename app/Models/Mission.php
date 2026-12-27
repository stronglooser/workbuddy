<?php

namespace App\Models;

use App\Schedule\WallClock;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ein Einsatz oder eine Nachbesprechung aus dem Zeitnachweis. Zeiten kommen
 * aus dem Nachweis, Fahrzeug, Funktion und Notiz trägt der Benutzer selbst ein.
 */
#[Fillable(['date', 'kind', 'starts_at', 'ends_at', 'vehicle', 'role', 'note'])]
class Mission extends Model
{
    public const KIND_MISSION = 'einsatz';

    public const KIND_DEBRIEF = 'nachbesprechung';

    public const KINDS = [
        self::KIND_MISSION => 'Einsatz',
        self::KIND_DEBRIEF => 'Nachbesprechung',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function minutes(): int
    {
        return max(0, WallClock::minutesBetween($this->starts_at, $this->ends_at));
    }

    /** Hat der Benutzer hier etwas eingetragen? Dann bleibt der Datensatz in jedem Fall erhalten. */
    public function hasOwnEntries(): bool
    {
        return filled($this->vehicle) || filled($this->role) || filled($this->note);
    }

    /**
     * Liegt der Beginn in der Nacht? Das Fenster reicht über Mitternacht.
     *
     * @param  array{0: string, 1: string}  $window  Beginn und Ende als HH:MM
     */
    public function startsAtNight(array $window): bool
    {
        $time = $this->starts_at->format('H:i');

        return $window[0] > $window[1]
            ? $time >= $window[0] || $time < $window[1]
            : $time >= $window[0] && $time < $window[1];
    }
}
