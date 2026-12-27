<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shift_types', function (Blueprint $table) {
            // Führt ein Dienst dieser Art zur Arbeitsstätte? Grundlage der Auswertung „Arbeitsfahrten".
            $table->boolean('commute')->default(true)->after('account');
        });

        $without = collect(config('workbuddy.defaults.shift_types'))
            ->filter(fn (array $type) => ($type['commute'] ?? true) === false)
            ->pluck('key')
            ->all();

        if ($without !== []) {
            DB::table('shift_types')->whereIn('key', $without)->update(['commute' => false]);
        }
    }

    public function down(): void
    {
        Schema::table('shift_types', fn (Blueprint $table) => $table->dropColumn('commute'));
    }
};
