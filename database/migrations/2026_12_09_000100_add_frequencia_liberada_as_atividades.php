<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('atividades', function (Blueprint $table) {
            // Só depois de liberada pelo administrador a atividade aparece para o Gestor de Frequência
            $table->dateTime('frequencia_liberada_em')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('atividades', function (Blueprint $table) {
            $table->dropColumn('frequencia_liberada_em');
        });
    }
};
