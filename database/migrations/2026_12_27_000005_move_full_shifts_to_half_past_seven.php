<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Dienstarten, deren Vorbelegung von 07:00 auf 07:30 wechselt. */
    private const KEYS = ['24h', 'split', 'zusatz', 'tausch', 'verfueger', 'freiwillig'];

    /**
     * Stellt vorbelegte Dienstarten um, die noch um 07:00 beginnen. Selbst
     * geänderte Zeiten und bereits gespeicherte Dienste bleiben, wie sie sind.
     */
    public function up(): void
    {
        DB::table('shift_types')->whereIn('key', self::KEYS)->where('starts_at', '07:00')->update(['starts_at' => '07:30']);
    }

    public function down(): void
    {
        DB::table('shift_types')->whereIn('key', self::KEYS)->where('starts_at', '07:30')->update(['starts_at' => '07:00']);
    }
};
