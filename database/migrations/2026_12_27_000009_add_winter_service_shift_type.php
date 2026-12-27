<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Bestehende Benutzer bekommen die Dienstart „Winterdienst" aus der Vorbelegung. */
    public function up(): void
    {
        $type = collect(config('workbuddy.defaults.shift_types'))->firstWhere('key', 'winterdienst');

        if (! $type) {
            return;
        }

        foreach (DB::table('shift_types')->distinct()->pluck('user_id') as $userId) {
            if (DB::table('shift_types')->where('user_id', $userId)->where('key', $type['key'])->exists()) {
                continue;
            }

            DB::table('shift_types')->insert([
                'user_id' => $userId,
                'key' => $type['key'],
                'name' => $type['name'],
                'short' => $type['short'],
                'starts_at' => $type['starts_at'],
                'duration_minutes' => $type['duration_minutes'],
                'credited_minutes' => $type['credited_minutes'],
                'account' => $type['account'] ?? 'jahr',
                'commute' => $type['commute'] ?? true,
                'sort' => (int) DB::table('shift_types')->where('user_id', $userId)->max('sort') + 1,
                'archived_at' => ($type['archived'] ?? false) ? now() : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Die Dienstart bleibt: An ihr können bereits Dienste hängen.
    }
};
