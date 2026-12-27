<?php

namespace App\Actions;

use App\Models\DutyOption;
use App\Models\ShiftType;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Legt für einen neuen Benutzer die Vorbelegung an: Dienstarten, Auswahllisten
 * und eine Rotationsregel. Alles lässt sich danach in der App ändern.
 */
final class SetUpNewUser
{
    public function __invoke(User $user, ?CarbonImmutable $firstShiftDay = null): void
    {
        if ($user->shiftTypes()->exists()) {
            return;
        }

        $ids = [];

        foreach (config('workbuddy.defaults.shift_types') as $sort => $type) {
            $ids[$type['key']] = $user->shiftTypes()->forceCreate([
                'user_id' => $user->id,
                'key' => $type['key'],
                'account' => $type['account'] ?? ShiftType::ACCOUNT_YEAR,
                'commute' => $type['commute'] ?? true,
                'side' => $type['side'] ?? false,
                'name' => $type['name'],
                'short' => $type['short'],
                'starts_at' => $type['starts_at'],
                'duration_minutes' => $type['duration_minutes'],
                'credited_minutes' => $type['credited_minutes'],
                'sort' => $sort,
                // Nur für Übernahmen aus alten Nachweisen: nicht in der Auswahl für neue Dienste.
                'archived_at' => ($type['archived'] ?? false) ? now() : null,
            ])->id;
        }

        DutyOption::seedDefaults($user);

        $firstShiftDay ??= CarbonImmutable::today();

        $user->rotationRules()->create([
            'name' => 'Regeldienst',
            'pattern' => array_map(
                fn (?string $key) => $key === null ? null : $ids[$key],
                config('workbuddy.defaults.rotation_pattern'),
            ),
            'reference_date' => $firstShiftDay,
            'valid_from' => $firstShiftDay,
            'confirm_required' => config('workbuddy.defaults.rotation_confirm'),
        ]);
    }
}
