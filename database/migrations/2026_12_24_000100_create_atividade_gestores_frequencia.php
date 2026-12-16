<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Gestor de frequência de atividades específicas (papel 'freq_atividade'): só vê o QR e a presença destas
        Schema::create('atividade_gestores_frequencia', function (Blueprint $table) {
            $table->id();
            $table->foreignId('atividade_id')->constrained('atividades')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['atividade_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('atividade_gestores_frequencia');
    }
};
