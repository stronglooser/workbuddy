<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Zweiter Abo-Link zum Weitergeben; leer, solange keiner erstellt wurde.
            $table->string('family_token', 64)->nullable()->unique()->after('calendar_token');
            // Zeigt der Link nur den geplanten Stand, also ohne Krankheit und Notizen?
            $table->boolean('family_planned_only')->default(true)->after('family_token');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['family_token']);
            $table->dropColumn(['family_token', 'family_planned_only']);
        });
    }
};
