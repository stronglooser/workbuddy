<?php

namespace App\Models;

use App\Timesheet\MissionLog;
use App\Timesheet\Reader;
use App\Timesheet\Statement;
use App\Timesheet\UnreadableTimesheet;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Ein hochgeladener Zeitnachweis eines Monats.
 */
#[Fillable(['month', 'data', 'file_path'])]
class Timesheet extends Model
{
    protected static function booted(): void
    {
        // Jeder gelesene Stand bringt seine Einsätze in den Rückblick, auch nach erneutem Einlesen.
        static::saved(function (Timesheet $timesheet) {
            if ($timesheet->wasChanged('data') || $timesheet->wasRecentlyCreated) {
                MissionLog::sync($timesheet->user, $timesheet->statement());
            }
        });
    }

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

    /**
     * Liest die abgelegte PDF neu ein, wenn der Leser seit dem Hochladen besser geworden ist.
     * So kommt eine Korrektur am Leser ohne erneutes Hochladen an.
     */
    public function rereadIfOutdated(): void
    {
        if (($this->data['reader'] ?? 1) >= Reader::VERSION || ! $this->file_path) {
            return;
        }

        $content = Storage::disk('local')->get($this->file_path);

        if ($content === null) {
            return;
        }

        try {
            $statement = (new Reader)->read($content);
        } catch (UnreadableTimesheet) {
            return;
        }

        // Nur übernehmen, wenn es derselbe Monat geblieben ist.
        if ($statement->month()->equalTo($this->month)) {
            $this->update(['data' => $statement->toArray() + ['reader' => Reader::VERSION]]);
        }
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
