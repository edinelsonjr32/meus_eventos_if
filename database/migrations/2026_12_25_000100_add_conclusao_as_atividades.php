<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('atividades', function (Blueprint $table) {
            // Atividade concluída pelo administrador: frequência encerrada, certificados da equipe emitidos e edição travada até reabrir
            $table->timestamp('concluida_em')->nullable();
            $table->foreignId('concluida_por')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('atividades', function (Blueprint $table) {
            $table->dropConstrainedForeignId('concluida_por');
            $table->dropColumn('concluida_em');
        });
    }
};
