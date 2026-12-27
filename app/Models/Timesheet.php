<?php

namespace App\Models;

use App\Timesheet\Statement;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ein hochgeladener Zeitnachweis eines Monats.
 */
#[Fillable(['month', 'data', 'file_path'])]
class Timesheet extends Model
{
    protected function casts(): array
    {
        return [
            'month' => 'immutable_date',
            'data' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function statement(): Statement
    {
        return Statement::fromArray($this->data);
    }

    public function title(): string
    {
        return $this->month->isoFormat('MMMM YYYY');
    }
}
