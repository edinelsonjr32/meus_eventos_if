<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A gestão confere a versão final enviada pelo autor: aceita ou recusa pedindo novos ajustes. Enquanto houver recusa, o
 * trabalho volta a "versão final pendente" e o autor reenvia, até a gestão aceitar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trabalhos', function (Blueprint $table) {
            $table->timestamp('versao_final_aceita_em')->nullable()->after('versao_final_enviada_em');
            $table->timestamp('versao_final_recusada_em')->nullable()->after('versao_final_aceita_em');
            $table->text('versao_final_recusa_motivo')->nullable()->after('versao_final_recusada_em');
            $table->unsignedSmallInteger('versao_final_recusas')->default(0)->after('versao_final_recusa_motivo');
        });
    }

    public function down(): void
    {
        Schema::table('trabalhos', function (Blueprint $table) {
            $table->dropColumn(['versao_final_aceita_em', 'versao_final_recusada_em', 'versao_final_recusa_motivo', 'versao_final_recusas']);
        });
    }
};
