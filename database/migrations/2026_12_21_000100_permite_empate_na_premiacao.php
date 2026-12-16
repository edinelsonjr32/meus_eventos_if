<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Trabalhos com a mesma nota geral ocupam a mesma colocação na categoria: a chave única
     * (evento, categoria, colocação) deixa de valer. Um trabalho continua com um só lugar (unique trabalho_id).
     */
    public function up(): void
    {
        // índice comum antes de remover o único, para a chave estrangeira de evento_id nunca ficar sem índice
        Schema::table('premiacoes', function (Blueprint $table) {
            $table->index(['evento_id', 'tipo_trabalho', 'colocacao'], 'premiacoes_evento_tipo_colocacao_idx');
        });
        Schema::table('premiacoes', function (Blueprint $table) {
            $table->dropUnique(['evento_id', 'tipo_trabalho', 'colocacao']);
        });
    }

    public function down(): void
    {
        // volta a exigir um trabalho por lugar: só é possível sem empates gravados
        Schema::table('premiacoes', function (Blueprint $table) {
            $table->unique(['evento_id', 'tipo_trabalho', 'colocacao']);
        });
        Schema::table('premiacoes', function (Blueprint $table) {
            $table->dropIndex('premiacoes_evento_tipo_colocacao_idx');
        });
    }
};
