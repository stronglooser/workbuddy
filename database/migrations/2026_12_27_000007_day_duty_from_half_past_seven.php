<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Der Tagesdienst geht von 07:30 bis 16:15 und zählt 8 Stunden. Stellt nur
     * Dienstarten um, die noch der alten Vorbelegung entsprechen; gespeicherte
     * Dienste bleiben, wie sie sind.
     */
    public function up(): void
    {
        DB::table('shift_types')
            ->where('key', 'tag')->where('starts_at', '07:00')->where('duration_minutes', 480)
            ->update(['starts_at' => '07:30', 'duration_minutes' => 525]);
    }

    public function down(): void
    {
        DB::table('shift_types')
            ->where('key', 'tag')->where('starts_at', '07:30')->where('duration_minutes', 525)
            ->update(['starts_at' => '07:00', 'duration_minutes' => 480]);
    }
};
