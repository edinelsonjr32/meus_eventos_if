<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('atividades', function (Blueprint $table) {
            // Dias e turnos da atividade: {"2026-12-14": ["manha", "tarde"]}. Vazio = horário corrido (início e fim).
            $table->json('turnos')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('atividades', function (Blueprint $table) {
            $table->dropColumn('turnos');
        });
    }
};
