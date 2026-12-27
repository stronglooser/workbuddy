<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['shift_type_id', 'date', 'starts_at', 'ends_at', 'credited_minutes', 'origin', 'status', 'note', 'station', 'vehicle', 'role', 'remarks', 'exercises'])]
class Shift extends Model
{
    public const ORIGIN_RULE = 'rule';

    public const ORIGIN_MANUAL = 'manual';

    public const ORIGIN_IMPORT = 'import';

    /** Nur berechnet, nie gespeichert: möglicher Diensttag nach Rhythmus, noch nicht bestätigt. */
    public const STATUS_POSSIBLE = 'possible';

    public const STATUS_PLANNED = 'planned';

    public const STATUS_WORKED = 'worked';

    public const STATUS_CANCELLED = 'cancelled';

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'credited_minutes' => 'integer',
            'exercises' => 'array',
        ];
    }

    /** Hat der Benutzer zu diesem Dienst Wache, Fahrzeug, Funktion, Besonderheiten oder Übungen eingetragen? */
    public function hasDetails(): bool
    {
        return filled($this->station) || filled($this->vehicle) || filled($this->role) || filled($this->remarks) || $this->exerciseList() !== [];
    }

    /** Wache, Fahrzeug und Funktion in einer Zeile. */
    public function assignmentLabel(): string
    {
        return collect([$this->station, $this->vehicle, $this->role])->filter()->implode(' · ');
    }

    /** @return list<array{name: string, pa: bool}> Übungen dieses Dienstes, pa: unter Atemschutz */
    public function exerciseList(): array
    {
        return array_values(array_map(
            fn (array $exercise) => ['name' => (string) $exercise['name'], 'pa' => (bool) ($exercise['pa'] ?? false)],
            array_filter((array) $this->exercises, fn ($exercise) => is_array($exercise) && filled($exercise['name'] ?? null)),
        ));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function shiftType(): BelongsTo
    {
        return $this->belongsTo(ShiftType::class);
    }
}
