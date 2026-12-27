<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['type', 'status', 'starts_on', 'ends_on', 'overnight', 'units', 'note'])]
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

    public const STATUS_PLANNED = 'geplant';

    public const STATUS_SUBMITTED = 'eingereicht';

    public const STATUS_APPROVED = 'genehmigt';

    public const STATUS_REJECTED = 'abgelehnt';

    /** Stand eines Antrags, für Abwesenheiten und Freiwünsche. */
    public const STATUSES = [
        self::STATUS_PLANNED => 'Geplant',
        self::STATUS_SUBMITTED => 'Eingereicht',
        self::STATUS_APPROVED => 'Genehmigt',
        self::STATUS_REJECTED => 'Abgelehnt',
    ];

    /** Bestehende und neue Einträge ohne Angabe gelten als genehmigt. */
    protected $attributes = ['status' => self::STATUS_APPROVED];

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

    /** Alles außer abgelehnten Anträgen: Das steht im Kalender und zählt im Konto. */
    public function scopeCounting(Builder $query): void
    {
        $query->where('status', '!=', self::STATUS_REJECTED);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_PLANNED, self::STATUS_SUBMITTED], true);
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
