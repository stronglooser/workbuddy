<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rotation_rules', function (Blueprint $table) {
            // dienste: mögliche Dienste im Kalender. plan: fiktiver Jahresdienstplan für Urlaub und Krankheit.
            $table->string('purpose', 10)->default('dienste')->after('name');
        });

        // Bestehende Einträge zuordnen: Wer zwei Regeln nebeneinander führt, hat den
        // Jahresplan als Sechs-Tage-Muster oder mit „abgeglichen bis" eingetragen.
        $rules = DB::table('rotation_rules')->get(['id', 'user_id', 'pattern', 'verified_until']);

        foreach ($rules->groupBy('user_id') as $ofUser) {
            if ($ofUser->count() < 2) {
                continue;
            }

            $plan = $ofUser->filter(
                fn ($rule) => $rule->verified_until !== null || count(json_decode($rule->pattern, true) ?? []) === 6,
            );

            // Mindestens eine Regel muss für die möglichen Dienste übrig bleiben.
            if ($plan->isNotEmpty() && $plan->count() < $ofUser->count()) {
                DB::table('rotation_rules')->whereIn('id', $plan->pluck('id'))->update(['purpose' => 'plan']);
            }
        }
    }

    public function down(): void
    {
        Schema::table('rotation_rules', fn (Blueprint $table) => $table->dropColumn('purpose'));
    }
};
