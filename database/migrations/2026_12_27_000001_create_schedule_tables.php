<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('short', 4);
            $table->string('starts_at', 5);
            // Anwesenheit nach der Uhr und die davon angerechnete Arbeitszeit, getrennt geführt.
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedSmallInteger('credited_minutes');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('rotation_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            // Liste aus Dienstart-IDs und null (frei), ein Eintrag je Tag des Musters.
            $table->json('pattern');
            // Tag, an dem das Muster mit dem ersten Eintrag beginnt.
            $table->date('reference_date');
            $table->date('valid_from');
            $table->date('valid_until')->nullable();
            // true: Rhythmustage sind nur mögliche Dienste und werden einzeln bestätigt.
            $table->boolean('confirm_required')->default(true);
            $table->timestamps();

            $table->index(['user_id', 'valid_from']);
        });

        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shift_type_id')->constrained()->restrictOnDelete();
            $table->date('date');
            // Ortszeit der Anwendung (APP_TIMEZONE), ohne Zeitzonenumrechnung.
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedSmallInteger('credited_minutes');
            // rule: ersetzt den Regeldienst dieses Tages, manual: von Hand, import: später.
            $table->string('origin', 10)->default('manual');
            // planned, worked, cancelled
            $table->string('status', 10)->default('planned');
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'date']);
        });

        Schema::create('absences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // urlaub, bu, krank, fortbildung, freischicht
            $table->string('type', 20);
            $table->date('starts_on');
            $table->date('ends_on');
            // Lehrgang mit Übernachtung: Stunden wie am Tag, aber durchgehend außer Haus.
            $table->boolean('overnight')->default(false);
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'starts_on', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('absences');
        Schema::dropIfExists('shifts');
        Schema::dropIfExists('rotation_rules');
        Schema::dropIfExists('shift_types');
    }
};
