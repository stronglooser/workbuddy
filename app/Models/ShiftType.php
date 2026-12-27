<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'short', 'starts_at', 'duration_minutes', 'credited_minutes', 'account', 'commute', 'side', 'sort', 'archived_at'])]
class ShiftType extends Model
{
    public const ACCOUNT_YEAR = 'jahr';

    public const ACCOUNT_VOLUNTARY = 'freiwillig';

    public const ACCOUNTS = [
        self::ACCOUNT_YEAR => 'Jahresarbeitszeitkonto',
        self::ACCOUNT_VOLUNTARY => 'Freiwilligendienst-Konto',
    ];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'credited_minutes' => 'integer',
            'commute' => 'boolean',
            'side' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    public function durationLabel(): string
    {
        return self::formatDuration($this->duration_minutes);
    }

    public static function formatDuration(int $minutes): string
    {
        // Dezimalstunden mit Komma, zum Beispiel 11,5 h.
        $hours = rtrim(rtrim(number_format($minutes / 60, 2, ',', '.'), '0'), ',');

        // Geschütztes Leerzeichen, damit Zahl und Einheit nicht getrennt umbrechen.
        return "{$hours}\u{a0}h";
    }
}
