<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nebendienste (Winterdienst, Rufbereitschaft) stehen im Kalender abgesetzt und zählen nicht als Dienst.
     * Bestehende Benutzer bekommen die Kennzeichnung und fehlende Nebendienst-Arten aus der Vorbelegung.
     */
    public function up(): void
    {
        Schema::table('shift_types', function (Blueprint $table) {
            $table->boolean('side')->default(false)->after('commute');
        });

        $side = collect(config('workbuddy.defaults.shift_types'))->filter(fn (array $type) => $type['side'] ?? false);

        if ($side->isEmpty()) {
            return;
        }

        DB::table('shift_types')->whereIn('key', $side->pluck('key')->all())->update(['side' => true]);

        foreach (DB::table('shift_types')->distinct()->pluck('user_id') as $userId) {
            foreach ($side as $type) {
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
                    'side' => true,
                    'sort' => (int) DB::table('shift_types')->where('user_id', $userId)->max('sort') + 1,
                    'archived_at' => ($type['archived'] ?? false) ? now() : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('shift_types', fn (Blueprint $table) => $table->dropColumn('side'));
    }
};
