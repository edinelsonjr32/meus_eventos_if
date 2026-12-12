<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trabalhos', function (Blueprint $table) {
            // Aviso da sessão e horário aos autores de pôsteres. A assinatura guarda o que foi informado (sessão, turnos, local):
            // se a sessão mudar depois, a assinatura atual deixa de bater e o trabalho volta a ficar pendente de aviso.
            $table->timestamp('sessao_notificada_em')->nullable();
            $table->string('sessao_aviso_assinatura', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('trabalhos', function (Blueprint $table) {
            $table->dropColumn(['sessao_notificada_em', 'sessao_aviso_assinatura']);
        });
    }
};
