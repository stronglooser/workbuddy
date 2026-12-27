<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Dienstarten, die bestehende Konten nachträglich bekommen. */
    private const NEW_KEYS = ['verfueger_frei', 'verfueger', 'freiwillig'];

    public function up(): void
    {
        Schema::create('work_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            // Nur die Abweichungen von der Vorbelegung in config/workbuddy.php.
            $table->json('values');
            $table->timestamps();
        });

        Schema::table('shift_types', function (Blueprint $table) {
            // Schlüssel der Vorbelegung, null bei selbst angelegten Dienstarten.
            $table->string('key', 20)->nullable()->after('user_id');
            // Konto, auf das der Dienst gebucht wird: jahr oder freiwillig.
            $table->string('account', 12)->default('jahr')->after('credited_minutes');
        });

        Schema::table('absences', function (Blueprint $table) {
            // Schichten (Urlaub, Krank) oder Tage (Lehrgang), die zählen; null: aus dem Dienstplan berechnet.
            $table->unsignedSmallInteger('units')->nullable()->after('overnight');
        });

        Schema::table('rotation_rules', function (Blueprint $table) {
            // Bis zu diesem Tag ist die Regel mit dem Jahresdienstplan abgeglichen; danach gilt sie als vorläufig.
            $table->date('verified_until')->nullable()->after('valid_until');
        });

        // Einzelne Tage, an denen der Jahresdienstplan vom Muster der Regel abweicht.
        Schema::create('plan_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            // Dienstart des zusätzlichen Plantages, null: an diesem Tag laut Plan kein Dienst.
            $table->foreignId('shift_type_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'date']);
        });

        $defaults = collect(config('workbuddy.defaults.shift_types'));

        foreach (DB::table('shift_types')->distinct()->pluck('user_id') as $userId) {
            foreach ($defaults as $type) {
                DB::table('shift_types')
                    ->where('user_id', $userId)
                    ->whereNull('key')
                    ->where('name', $type['name'])
                    ->update(['key' => $type['key']]);
            }

            $sort = (int) DB::table('shift_types')->where('user_id', $userId)->max('sort');

            foreach ($defaults->whereIn('key', self::NEW_KEYS) as $type) {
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
                    'sort' => ++$sort,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_exceptions');
        Schema::table('rotation_rules', fn (Blueprint $table) => $table->dropColumn('verified_until'));
        Schema::table('absences', fn (Blueprint $table) => $table->dropColumn('units'));
        Schema::table('shift_types', fn (Blueprint $table) => $table->dropColumn(['key', 'account']));
        Schema::dropIfExists('work_rules');
    }
};
