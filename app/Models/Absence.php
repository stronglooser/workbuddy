<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['type', 'starts_on', 'ends_on', 'overnight', 'units', 'note'])]
class Absence extends Model
{
    public const TYPES = [
        'urlaub' => 'Urlaub',
        'bu' => 'BU-Tag',
        'krank' => 'Krank',
        'fortbildung' => 'Lehrgang',
        'sperrtag' => 'Sperrtag',
        'freischicht' => 'Freischicht',
    ];

    /** Arten, bei denen die Schichten des Dienstplans zählen. */
    public const SHIFT_BASED = ['urlaub', 'krank'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'overnight' => 'boolean',
            'units' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        $label = self::TYPES[$this->type] ?? $this->type;

        return $this->overnight ? $label.' mit Übernachtung' : $label;
    }

    /** Urlaub und Krankheit zählen in Schichten nach Dienstplan. */
    public function countsShifts(): bool
    {
        return in_array($this->type, self::SHIFT_BASED, true);
    }

    /** Ein Lehrgang zählt je Lehrgangstag wie ein Tagesdienst. */
    public function countsDays(): bool
    {
        return $this->type === 'fortbildung';
    }

    public function calendarDays(): int
    {
        return (int) round($this->starts_on->diffInDays($this->ends_on)) + 1;
    }

    public function covers(CarbonImmutable $date): bool
    {
        return $this->starts_on->lte($date) && $this->ends_on->gte($date);
    }
}
