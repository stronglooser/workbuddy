<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'purpose', 'pattern', 'reference_date', 'valid_from', 'valid_until', 'verified_until', 'confirm_required'])]
class RotationRule extends Model
{
    /** Mögliche Dienste: die Ringe im Kalender, die einzeln bestätigt werden. */
    public const PURPOSE_SHIFTS = 'dienste';

    /** Fiktiver Jahresdienstplan: Grundlage für Urlaub und Krankheit, nicht im Kalender. */
    public const PURPOSE_PLAN = 'plan';

    public const PURPOSES = [
        self::PURPOSE_SHIFTS => 'Mögliche Dienste im Kalender',
        self::PURPOSE_PLAN => 'Jahresplan für Urlaub und Krankheit',
    ];

    protected $attributes = ['purpose' => self::PURPOSE_SHIFTS];

    public function isPlan(): bool
    {
        return $this->purpose === self::PURPOSE_PLAN;
    }

    protected function casts(): array
    {
        return [
            'pattern' => 'array',
            'reference_date' => 'immutable_date',
            'valid_from' => 'immutable_date',
            'valid_until' => 'immutable_date',
            'verified_until' => 'immutable_date',
            'confirm_required' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function appliesOn(CarbonImmutable $date): bool
    {
        return $this->valid_from->lte($date)
            && ($this->valid_until === null || $this->valid_until->gte($date));
    }

    /** Liegt der Tag hinter dem Stand, bis zu dem die Regel mit dem Jahresdienstplan abgeglichen ist? */
    public function isProvisionalOn(CarbonImmutable $date): bool
    {
        return $this->verified_until !== null && $this->verified_until->lt($date);
    }

    /**
     * Dienstart-ID für diesen Tag oder null, wenn das Muster frei vorsieht.
     */
    public function shiftTypeIdOn(CarbonImmutable $date): ?int
    {
        $pattern = array_values($this->pattern ?? []);
        $length = count($pattern);

        if ($length === 0) {
            return null;
        }

        $days = (int) round($this->reference_date->startOfDay()->diffInDays($date->startOfDay(), false));
        $index = (($days % $length) + $length) % $length;

        return $pattern[$index] === null ? null : (int) $pattern[$index];
    }
}
