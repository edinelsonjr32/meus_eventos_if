<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trabalho_avaliacoes', function (Blueprint $table) {
            // Liberação individual da gestão para o avaliador alterar uma avaliação já concluída (uma única vez)
            $table->dateTime('edicao_liberada_em')->nullable()->after('concluida_em');
            $table->foreignId('edicao_liberada_por')->nullable()->after('edicao_liberada_em')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('trabalho_avaliacoes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('edicao_liberada_por');
            $table->dropColumn('edicao_liberada_em');
        });
    }
};
