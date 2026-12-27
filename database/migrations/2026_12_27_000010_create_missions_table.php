<?php

use App\Models\Timesheet;
use App\Timesheet\MissionLog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Einsätze und Nachbesprechungen aus den Zeitnachweisen, für den Rückblick.
        Schema::create('missions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Tag des Dienstes, in dem der Einsatz lag; der Einsatz selbst kann am Folgetag sein.
            $table->date('date');
            $table->string('kind', 20);
            // Ortszeit ohne Umrechnung, wie bei den Diensten.
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            // Von Hand ergänzt; ein neu gelesener Nachweis fasst diese Felder nicht an.
            $table->string('vehicle', 60)->nullable();
            $table->string('role', 60)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'date']);
        });

        // Schon hochgeladene Nachweise liefern ihre Einsätze gleich mit, ohne neues Hochladen.
        Timesheet::query()->with('user')->get()->each(function (Timesheet $timesheet) {
            if ($timesheet->user) {
                MissionLog::sync($timesheet->user, $timesheet->statement());
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('missions');
    }
};
