<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trabalho_configs', function (Blueprint $table) {
            $table->boolean('inscricao_avaliadores_ativa')->default(false);
            $table->dateTime('inscricao_avaliadores_inicio')->nullable();
            $table->dateTime('inscricao_avaliadores_fim')->nullable();
            $table->unsignedSmallInteger('limite_trabalhos_avaliador')->default(5);
        });

        // Inscrição da pessoa como avaliadora de apresentações em um evento (uma por evento)
        Schema::create('avaliador_inscricoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evento_id')->constrained('eventos')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('telefone', 30)->nullable();
            $table->string('instituicao');
            $table->string('titulacao', 120)->nullable();
            $table->string('area_atuacao');
            $table->string('curriculo_url', 500)->nullable();
            $table->text('motivacao')->nullable();
            $table->timestamps();

            $table->unique(['evento_id', 'user_id']);
        });

        // Trabalhos que a pessoa quer avaliar. Só vira avaliação (vínculo) quando a gestão aprova.
        Schema::create('avaliador_inscricao_trabalhos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inscricao_id')->constrained('avaliador_inscricoes')->cascadeOnDelete();
            $table->foreignId('trabalho_id')->constrained('trabalhos')->cascadeOnDelete();
            $table->string('status', 15)->default('aguardando');   // aguardando | aprovada | recusada
            $table->text('parecer')->nullable();
            $table->foreignId('decidido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decidido_em')->nullable();
            $table->timestamps();

            $table->unique(['inscricao_id', 'trabalho_id']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('avaliador_inscricao_trabalhos');
        Schema::dropIfExists('avaliador_inscricoes');
        Schema::table('trabalho_configs', function (Blueprint $table) {
            $table->dropColumn(['inscricao_avaliadores_ativa', 'inscricao_avaliadores_inicio', 'inscricao_avaliadores_fim', 'limite_trabalhos_avaliador']);
        });
    }
};
