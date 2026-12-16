<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trabalho_configs', function (Blueprint $table) {
            // Data e hora em que a gestão publicou o resultado de cada fase no site do evento (null = não publicado)
            $table->timestamp('resultado_triagem_publicado_em')->nullable();
            $table->timestamp('resultado_escrita_publicado_em')->nullable();
            $table->timestamp('resultado_apresentacao_publicado_em')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('trabalho_configs', function (Blueprint $table) {
            $table->dropColumn(['resultado_triagem_publicado_em', 'resultado_escrita_publicado_em', 'resultado_apresentacao_publicado_em']);
        });
    }
};
