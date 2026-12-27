<?php

use App\Models\DutyOption;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Auswahllisten für die Einteilung: Wachen, Fahrzeuge, Funktionen, Übungsarten.
        Schema::create('duty_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('name', 60);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'kind', 'name']);
        });

        Schema::table('shifts', function (Blueprint $table) {
            // Einteilung im Dienst, vom Benutzer eingetragen. Text statt Verweis, wie bei den Einsätzen.
            $table->string('station', 60)->nullable()->after('note');
            $table->string('vehicle', 60)->nullable()->after('station');
            $table->string('role', 60)->nullable()->after('vehicle');
            $table->string('remarks', 500)->nullable()->after('role');
            // Liste aus Name und „unter Atemschutz".
            $table->json('exercises')->nullable()->after('remarks');
        });

        // Bestehende Benutzer bekommen die Listen aus der Vorbelegung.
        User::query()->get()->each(fn (User $user) => DutyOption::seedDefaults($user));
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn(['station', 'vehicle', 'role', 'remarks', 'exercises']);
        });

        Schema::dropIfExists('duty_options');
    }
};
