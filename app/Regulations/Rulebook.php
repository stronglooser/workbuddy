<?php

namespace App\Regulations;

use App\Models\User;

/**
 * Die Regelwerte eines Benutzers: Vorbelegung aus config/workbuddy.php,
 * überschrieben mit dem, was der Benutzer selbst eingestellt hat.
 */
final class Rulebook
{
    /**
     * Felder der Seite „Regelwerte": Schlüssel => [Gruppe, Bezeichnung, Einheit, kleinster, größter Wert, Schritt].
     */
    public const FIELDS = [
        'annual_target_hours' => ['Jahresarbeitszeit', 'Geschuldete Arbeitszeit im Jahr', 'Stunden', 0, 4000, 1],
        'annual_presence_hours' => ['Jahresarbeitszeit', 'Anwesenheit im Jahr', 'Stunden', 0, 8784, 1],
        'shifts_per_year' => ['Jahresarbeitszeit', 'Schichten im Jahr', 'Schichten', 0, 366, 1],
        'part_time_percent' => ['Jahresarbeitszeit', 'Teilzeitumfang', 'Prozent', 1, 100, 0.01],
        'shift_credit_hours' => ['Dienste', 'Eine 24-Stunden-Schicht zählt', 'Stunden', 0, 24, 0.25],
        'day_duty_hours' => ['Dienste', 'Ein Tagesdienst oder Lehrgangstag zählt', 'Stunden', 0, 24, 0.25],
        'month_min_shifts' => ['Dienste', 'Schichten im Monat, mindestens', 'Schichten', 0, 31, 1],
        'month_max_shifts' => ['Dienste', 'Schichten im Monat, höchstens', 'Schichten', 0, 31, 1],
        'month_max_shifts_council' => ['Dienste', 'Höchstens mit Zustimmung des Betriebsrats', 'Schichten', 0, 31, 1],
        'vacation_shifts' => ['Urlaub und freie Tage', 'Urlaub im Jahr', 'Schichten', 0, 60, 1],
        'vacation_block_min_shifts' => ['Urlaub und freie Tage', 'Kleinster Urlaubsblock', 'Schichten', 0, 20, 1],
        'vacation_long_block_days' => ['Urlaub und freie Tage', 'Ein Urlaubsblock im Jahr, mindestens', 'Tage', 0, 60, 1],
        'bu_days' => ['Urlaub und freie Tage', 'BU-Tage im Jahr', 'Tage', 0, 60, 1],
        'bu_days_in_row' => ['Urlaub und freie Tage', 'BU-Tage am Stück', 'Tage', 0, 31, 1],
        'lock_days' => ['Urlaub und freie Tage', 'Sperrtage im Jahr', 'Tage', 0, 60, 1],
        'free_wish_1_shifts' => ['Urlaub und freie Tage', 'Freiwunsch 1 je Monat', 'Schichten', 0, 31, 1],
        'free_wish_2_shifts' => ['Urlaub und freie Tage', 'Freiwunsch 2 je Monat, im Schnitt', 'Schichten', 0, 31, 1],
        'wish_months_ahead' => ['Urlaub und freie Tage', 'Freiwünsche abgeben zum Ersten, Monate im Voraus', 'Monate', 1, 6, 1],
        'holiday_credit_hours' => ['Feiertage', 'Gutschrift je Feiertag', 'Stunden', 0, 24, 0.25],
        'holiday_worked_extra_hours' => ['Feiertage', 'Zusätzlich bei 24-Stunden-Schicht am Feiertag', 'Stunden', 0, 24, 0.25],
        'ampel_green_hours' => ['Ampel und Jahresende', 'Grün bis zu diesem Schnitt je verbleibendem Monat', 'Stunden', 0, 744, 0.25],
        'ampel_yellow_hours' => ['Ampel und Jahresende', 'Gelb bis zu diesem Schnitt je verbleibendem Monat', 'Stunden', 0, 744, 0.25],
        'overtime_transfer_percent' => ['Ampel und Jahresende', 'Anteil eines Plus fürs Überstundenkonto', 'Prozent', 0, 100, 0.01],
        'carry_over_shifts' => ['Ampel und Jahresende', 'Ins Folgejahr übertragbar', 'Schichten', 0, 20, 1],
        'flex_minutes' => ['Gleitzeit', 'Gleitzeit je 24-Stunden-Dienst, höchstens', 'Minuten', 0, 120, 1],
    ];

    public const WEEKDAYS = [5 => 'Montag bis Freitag', 6 => 'Montag bis Samstag', 7 => 'An jedem Wochentag'];

    /** @param array<string, mixed> $values */
    private function __construct(private readonly array $values) {}

    public static function for(User $user): self
    {
        return new self(array_merge(self::defaults(), self::clean($user->workRule?->values ?? [])));
    }

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return config('workbuddy.defaults.rules');
    }

    /**
     * Speichert nur, was von der Vorbelegung abweicht.
     *
     * @param  array<string, mixed>  $values
     */
    public static function store(User $user, array $values): void
    {
        $defaults = self::defaults();
        $changed = array_filter(
            self::clean($values),
            fn ($value, $key) => $value != $defaults[$key],
            ARRAY_FILTER_USE_BOTH,
        );

        $user->workRule()->updateOrCreate([], ['values' => $changed]);
        $user->unsetRelation('workRule');
    }

    public function number(string $key): float
    {
        return (float) $this->values[$key];
    }

    public function int(string $key): int
    {
        return (int) round($this->number($key));
    }

    /** Ein Stundenwert in Minuten. */
    public function minutes(string $key): int
    {
        return (int) round($this->number($key) * 60);
    }

    public function state(): ?string
    {
        return $this->values['state'] ?: null;
    }

    /** Geschuldete Arbeitszeit im Jahr in Minuten, bei Teilzeit anteilig. */
    public function annualTargetMinutes(): int
    {
        return (int) round($this->minutes('annual_target_hours') * $this->number('part_time_percent') / 100);
    }

    /** Zahl mit Komma und ohne überflüssige Nullen, für Texte. */
    public function text(string $key): string
    {
        return rtrim(rtrim(number_format($this->number($key), 2, ',', '.'), '0'), ',');
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed> nur bekannte Schlüssel
     */
    private static function clean(array $values): array
    {
        return array_intersect_key($values, self::defaults());
    }
}
