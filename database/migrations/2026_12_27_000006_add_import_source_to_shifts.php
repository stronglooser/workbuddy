<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            // Kennung des Termins in der importierten Kalenderdatei, damit ein zweiter Import nichts doppelt anlegt.
            $table->string('source_uid', 64)->nullable()->after('note');
            $table->index(['user_id', 'source_uid']);
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'source_uid']);
            $table->dropColumn('source_uid');
        });
    }
};
