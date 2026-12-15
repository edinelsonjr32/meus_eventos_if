<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trabalhos', function (Blueprint $table) {
            // Gestão marca que o trabalho aprovado não foi apresentado (não comparecimento). Reversível.
            $table->timestamp('nao_compareceu_em')->nullable();
            $table->foreignId('nao_compareceu_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nao_compareceu_motivo', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('trabalhos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('nao_compareceu_por');
            $table->dropColumn(['nao_compareceu_em', 'nao_compareceu_motivo']);
        });
    }
};
