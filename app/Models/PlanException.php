<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ein Tag, an dem der Jahresdienstplan vom Muster der Rotationsregel
 * abweicht: zusätzlicher Plantag (mit Dienstart) oder gestrichener (ohne).
 */
#[Fillable(['date', 'shift_type_id'])]
class PlanException extends Model
{
    protected function casts(): array
    {
        return ['date' => 'immutable_date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
