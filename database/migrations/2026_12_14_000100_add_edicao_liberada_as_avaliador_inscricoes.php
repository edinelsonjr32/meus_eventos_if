<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Depois de enviada, a inscrição fica bloqueada; a gestão libera a alteração (vale para um novo envio). */
    public function up(): void
    {
        Schema::table('avaliador_inscricoes', function (Blueprint $table) {
            $table->timestamp('edicao_liberada_em')->nullable()->after('motivacao');
            $table->foreignId('edicao_liberada_por')->nullable()->after('edicao_liberada_em')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('avaliador_inscricoes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('edicao_liberada_por');
            $table->dropColumn('edicao_liberada_em');
        });
    }
};
