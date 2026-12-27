<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['type', 'starts_on', 'ends_on', 'overnight', 'note'])]
class Absence extends Model
{
    public const TYPES = [
        'urlaub' => 'Urlaub',
        'bu' => 'BU-Tag',
        'krank' => 'Krank',
        'fortbildung' => 'Lehrgang',
        'freischicht' => 'Freischicht',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'overnight' => 'boolean',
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

    public function covers(CarbonImmutable $date): bool
    {
        return $this->starts_on->lte($date) && $this->ends_on->gte($date);
    }
}
