<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ein Eintrag einer Auswahlliste für die Einteilung am Dienst. Am Dienst und am
 * Einsatz steht der Name als Text, damit alte Einträge lesbar bleiben, wenn die
 * Liste sich ändert.
 */
#[Fillable(['kind', 'name', 'sort'])]
class DutyOption extends Model
{
    public const KIND_STATION = 'station';

    public const KIND_VEHICLE = 'vehicle';

    public const KIND_ROLE = 'role';

    public const KIND_EXERCISE = 'exercise';

    /** Art => Überschrift der Liste und Bezeichnung eines Eintrags. */
    public const KINDS = [
        self::KIND_STATION => ['Wachen', 'Wache'],
        self::KIND_VEHICLE => ['Fahrzeuge', 'Fahrzeug'],
        self::KIND_ROLE => ['Funktionen', 'Funktion'],
        self::KIND_EXERCISE => ['Übungsarten', 'Übungsart'],
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Vorbelegung aus der Konfiguration, nur für Listen, die noch leer sind. */
    public static function seedDefaults(User $user): void
    {
        $present = $user->dutyOptions()->pluck('kind')->unique()->all();

        foreach (config('workbuddy.defaults.duty_options', []) as $kind => $names) {
            if (! isset(self::KINDS[$kind]) || in_array($kind, $present, true)) {
                continue;
            }

            foreach (array_values($names) as $sort => $name) {
                $user->dutyOptions()->create(['kind' => $kind, 'name' => $name, 'sort' => $sort]);
            }
        }
    }

    /**
     * Die Listen eines Benutzers, je Art die Namen in seiner Reihenfolge.
     *
     * @return array<string, list<string>>
     */
    public static function listsFor(User $user): array
    {
        $options = $user->dutyOptions()->get()->groupBy('kind');

        return array_map(
            fn (string $kind) => $options->get($kind, collect())->pluck('name')->all(),
            array_combine(array_keys(self::KINDS), array_keys(self::KINDS)),
        );
    }
}
