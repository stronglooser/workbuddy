<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('absences', function (Blueprint $table) {
            // geplant, eingereicht, genehmigt, abgelehnt. Bestehende Einträge gelten als genehmigt.
            $table->string('status', 12)->default('genehmigt')->after('type');
        });

        // Freiwünsche für die Monatsplanung: ein Wunsch je Tag.
        Schema::create('free_wishes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            // fw1, fw2
            $table->string('kind', 6);
            // geplant, eingereicht, genehmigt, abgelehnt
            $table->string('status', 12)->default('geplant');
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('free_wishes');
        Schema::table('absences', fn (Blueprint $table) => $table->dropColumn('status'));
    }
};
