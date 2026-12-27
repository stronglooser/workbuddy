<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Zeitnachweise der Zeitwirtschaft: einer je Monat, gelesene Tabelle plus die abgelegte PDF.
        Schema::create('timesheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Erster Tag des Monats, zu dem der Nachweis gehört.
            $table->date('month');
            // Tageszeilen, Summen und Kontostände; keine Angaben zur Person.
            $table->json('data');
            // Ablage der PDF auf der geschützten Platte, außerhalb des öffentlichen Ordners.
            $table->string('file_path', 191)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timesheets');
    }
};
