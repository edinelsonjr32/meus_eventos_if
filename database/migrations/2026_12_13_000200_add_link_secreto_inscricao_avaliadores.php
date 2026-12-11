<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trabalho_configs', function (Blueprint $t) {
            // código secreto do link de inscrição (o link não é público: só quem recebe da organização consegue abrir)
            $t->string('inscricao_avaliadores_token', 40)->nullable()->unique();
            // alunos só podem se inscrever se a gestão permitir (padrão: não)
            $t->boolean('inscricao_avaliadores_aceita_alunos')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('trabalho_configs', function (Blueprint $t) {
            $t->dropUnique(['inscricao_avaliadores_token']);
            $t->dropColumn(['inscricao_avaliadores_token', 'inscricao_avaliadores_aceita_alunos']);
        });
    }
};
