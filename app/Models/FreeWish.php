<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ein Freiwunsch für die Monatsplanung: An diesem Tag möchte der Benutzer
 * nicht eingeteilt werden.
 */
#[Fillable(['date', 'kind', 'status', 'note'])]
class FreeWish extends Model
{
    public const KINDS = ['fw1' => 'Freiwunsch 1', 'fw2' => 'Freiwunsch 2'];

    protected function casts(): array
    {
        return ['date' => 'immutable_date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function statusLabel(): string
    {
        return Absence::STATUSES[$this->status] ?? $this->status;
    }

    /** Ein abgelehnter Wunsch verbraucht nichts. */
    public function counts(): bool
    {
        return $this->status !== Absence::STATUS_REJECTED;
    }

    public function isDecided(): bool
    {
        return in_array($this->status, [Absence::STATUS_APPROVED, Absence::STATUS_REJECTED], true);
    }
}
