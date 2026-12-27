<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['shift_type_id', 'date', 'starts_at', 'ends_at', 'credited_minutes', 'origin', 'status', 'note'])]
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
        ];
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
