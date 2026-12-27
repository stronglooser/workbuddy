<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Regelwerte eines Benutzers, soweit sie von der Vorbelegung abweichen.
 */
#[Fillable(['values'])]
class WorkRule extends Model
{
    protected function casts(): array
    {
        return ['values' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
